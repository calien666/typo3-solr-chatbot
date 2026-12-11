<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Retrieval;

use Calien\SolrChatbot\Domain\RetrievalConfiguration;
use Calien\SolrChatbot\Domain\RetrievalScope;
use Calien\SolrChatbot\Domain\RetrievedChunk;
use Calien\SolrChatbot\Domain\ScoredChunk;
use Calien\SolrChatbot\Exception\RetrievalFailedException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Finds the chunks that best answer a visitor's question: a lexical and a vector query, both restricted to the chunks
 * of the scope's site that the visitor may see, fused with Reciprocal Rank Fusion and boosted by the type and age of
 * the chunks. Without vectors, for example while Ollama is down, the lexical results are returned alone.
 */
#[Autoconfigure(public: true)]
final readonly class RetrievalService
{
    /**
     * Key of the lexical rank in ScoredChunk::$ranks
     */
    public const LEXICAL = 0;

    /**
     * Key of the vector rank in ScoredChunk::$ranks
     */
    public const VECTOR = 1;

    private const FIELDS = 'id,uid,chunkAnchor_stringS,title,pageTitle_stringS,url,content,type,chunkDate_dateS';

    public function __construct(
        private RequestFactory $requestFactory,
        private LexicalQueryBuilder $lexicalQueryBuilder,
        private ReciprocalRankFusion $fusion,
        private Context $context,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return list<ScoredChunk> Best first
     * @throws RetrievalFailedException when the lexical query fails
     */
    public function retrieve(string $question, RetrievalScope $scope, RetrievalConfiguration $configuration): array
    {
        $lexical = $this->select($scope, $this->lexicalQueryBuilder->parameters($question, $configuration), $configuration->vectorTopK);
        try {
            $vector = $this->select($scope, [
                ['q', sprintf('{!knn_text_to_vector model=language-models f=vector topK=%d v=$question}', $configuration->vectorTopK)],
                ['question', $question],
            ], $configuration->vectorTopK);
        } catch (RetrievalFailedException $exception) {
            $this->logger->warning('The vector query of Solr core {core} failed, only lexical results are used: {message}', [
                'core' => $scope->core->name,
                'message' => $exception->getMessage(),
            ]);
            $vector = [];
        }
        $now = $this->context->getPropertyFromAspect('date', 'full');
        return $this->fusion->fuse([
            self::LEXICAL => $lexical,
            self::VECTOR => $vector,
        ], $configuration, $now instanceof \DateTimeImmutable ? $now : null);
    }

    /**
     * @param list<array{string, string}> $query The query parameters, `q` and the parameters it references
     * @return list<RetrievedChunk>
     */
    private function select(RetrievalScope $scope, array $query, int $rows): array
    {
        $parameters = [
            ['defType', 'lucene'],
            ...$query,
            ['fq', 'isChatbotChunk_boolS:true'],
            ['fq', sprintf('siteHash:"%s"', addcslashes($scope->siteHash, '"\\'))],
            ['fq', '{!typo3access}' . implode(',', $scope->userGroups)],
            ['fl', self::FIELDS],
            ['rows', (string)$rows],
            ['wt', 'json'],
        ];
        $uri = $scope->core->coreUri . 'select?' . implode('&', array_map(static fn(array $pair): string => rawurlencode($pair[0]) . '=' . rawurlencode($pair[1]), $parameters));
        $options = [
            'http_errors' => false,
        ];
        if ($scope->core->username !== '') {
            $options['auth'] = [$scope->core->username, $scope->core->password];
        }
        try {
            $response = $this->requestFactory->request($uri, 'GET', $options);
        } catch (ClientExceptionInterface $exception) {
            throw new RetrievalFailedException(sprintf('Solr core %s did not answer: %s', $scope->core->name, $exception->getMessage()), 1796944236, $exception);
        }
        $result = json_decode((string)$response->getBody(), true);
        if ($response->getStatusCode() !== 200 || !is_array($result) || !is_array($result['response']['docs'] ?? null)) {
            throw new RetrievalFailedException(sprintf('Solr core %s refused the query (HTTP %d).', $scope->core->name, $response->getStatusCode()), 1796944237);
        }
        $chunks = [];
        foreach ($result['response']['docs'] as $doc) {
            if (is_array($doc)) {
                $chunks[] = $this->chunk($doc);
            }
        }
        return $chunks;
    }

    /**
     * @param array<mixed> $doc
     */
    private function chunk(array $doc): RetrievedChunk
    {
        return new RetrievedChunk(
            id: (string)($doc['id'] ?? ''),
            pageUid: (int)($doc['uid'] ?? 0),
            anchor: (string)($doc['chunkAnchor_stringS'] ?? ''),
            title: (string)($doc['title'] ?? ''),
            pageTitle: (string)($doc['pageTitle_stringS'] ?? ''),
            url: (string)($doc['url'] ?? ''),
            content: (string)($doc['content'] ?? ''),
            type: (string)($doc['type'] ?? ''),
            date: $this->date($doc['chunkDate_dateS'] ?? null),
        );
    }

    private function date(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i:s+', $value, new \DateTimeZone('UTC'));
        return $date === false ? null : $date;
    }
}
