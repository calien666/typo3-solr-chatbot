<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Solr;

use Calien\SolrChatbot\Domain\ChunkCoverage;
use Calien\SolrChatbot\Domain\SolrCore;
use Calien\SolrChatbot\Exception\SolrCoreNotReachableException;
use Calien\SolrChatbot\Exception\SolrQueryFailedException;
use Psr\Http\Client\ClientExceptionInterface;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Finds indexed page documents of a site that have no chunk, with one query per core that returns at most five of
 * them: a chunk points to its page document through chunkPageDocument_stringS, and a join excludes those pages.
 */
final readonly class ChunkCoverageClient
{
    private const SAMPLE_SIZE = 5;

    public function __construct(
        private RequestFactory $requestFactory,
    ) {}

    public function pagesWithoutChunks(SolrCore $core, string $siteHash): ChunkCoverage
    {
        $parameters = [
            ['defType', 'lucene'],
            ['q', '*:*'],
            ['fq', 'type:pages'],
            ['fq', sprintf('siteHash:"%s"', addcslashes($siteHash, '"\\'))],
            ['fq', '-isChatbotChunk_boolS:true'],
            ['fq', '-_query_:"{!join from=chunkPageDocument_stringS to=id}isChatbotChunk_boolS:true"'],
            ['fl', 'url'],
            ['rows', (string)self::SAMPLE_SIZE],
            ['wt', 'json'],
        ];
        $query = implode('&', array_map(static fn(array $pair): string => rawurlencode($pair[0]) . '=' . rawurlencode($pair[1]), $parameters));
        $options = [
            'http_errors' => false,
        ];
        if ($core->username !== '') {
            $options['auth'] = [$core->username, $core->password];
        }
        try {
            $response = $this->requestFactory->request($core->coreUri . 'select?' . $query, 'GET', $options);
        } catch (ClientExceptionInterface $exception) {
            throw new SolrCoreNotReachableException(sprintf('Solr core %s did not answer: %s', $core->name, $exception->getMessage()), 1796944028, $exception);
        }
        $result = json_decode((string)$response->getBody(), true);
        if ($response->getStatusCode() !== 200 || !is_array($result) || !is_array($result['response'] ?? null)) {
            throw new SolrQueryFailedException(sprintf('Solr core %s could not list pages without chunks (HTTP %d).', $core->name, $response->getStatusCode()), 1796944029);
        }
        $urls = [];
        foreach (is_array($result['response']['docs'] ?? null) ? $result['response']['docs'] : [] as $doc) {
            if (is_array($doc) && is_string($doc['url'] ?? null)) {
                $urls[] = $doc['url'];
            }
        }
        return new ChunkCoverage((int)($result['response']['numFound'] ?? 0), $urls);
    }
}
