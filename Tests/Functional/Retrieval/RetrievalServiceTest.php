<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Retrieval;

use Calien\SolrChatbot\Domain\RetrievalConfiguration;
use Calien\SolrChatbot\Domain\RetrievalScope;
use Calien\SolrChatbot\Domain\ScoredChunk;
use Calien\SolrChatbot\Domain\SolrCore;
use Calien\SolrChatbot\Exception\RetrievalFailedException;
use Calien\SolrChatbot\Retrieval\RetrievalService;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use Calien\SolrChatbot\Tests\Functional\WireMockTrait;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Core\Environment;

final class RetrievalServiceTest extends AbstractFunctionalTestCase
{
    use WireMockTrait;

    private const QUESTION = 'How long is the notice period?';

    protected function setUp(): void
    {
        parent::setUp();
        if ((string)getenv('MOCK_BASE_URL') === '') {
            $this->markTestSkipped('MOCK_BASE_URL is not set; run the suite through Build/Scripts/runTests.sh.');
        }
        $this->resetWireMock();
    }

    #[Test]
    public function bothQueriesAreRestrictedToTheChunksTheVisitorMaySee(): void
    {
        $this->stubLexical([]);
        $this->stubVector([]);

        $this->get(RetrievalService::class)->retrieve(self::QUESTION, $this->scope([0, -2, 7]), $this->configuration());

        $requests = $this->findRequests('GET', '/solr/core_en/select', 'urlPath');
        $this->assertCount(2, $requests);
        foreach ($requests as $request) {
            $parameters = $this->queryParameters($request['url']);
            $this->assertEqualsCanonicalizing([
                'isChatbotChunk_boolS:true',
                'siteHash:"a1b2"',
                '{!typo3access}0,-2,7',
            ], $parameters['fq'] ?? []);
            $this->assertSame([self::QUESTION], $parameters['question'] ?? null);
            $this->assertSame(['lucene'], $parameters['defType'] ?? null, 'EXT:solr\'s select handler defaults to edismax, which ignores local params in q.');
            $this->assertSame(['20'], $parameters['rows'] ?? null);
        }
        $lexical = $this->queryParameters($requests[0]['url']);
        $vector = $this->queryParameters($requests[1]['url']);
        if (str_contains($lexical['q'][0] ?? '', 'knn')) {
            [$lexical, $vector] = [$vector, $lexical];
        }
        $this->assertSame(['{!edismax qf=$qf v=$question}'], $lexical['q']);
        $this->assertSame(['title content'], $lexical['qf'] ?? null);
        $this->assertSame(['{!knn_text_to_vector model=language-models f=vector topK=20 v=$question}'], $vector['q']);
    }

    #[Test]
    public function resultsOfBothQueriesAreFused(): void
    {
        $this->stubLexical([$this->doc('a'), $this->doc('b')]);
        $this->stubVector([$this->doc('c'), $this->doc('a')]);

        $result = $this->get(RetrievalService::class)->retrieve(self::QUESTION, $this->scope([0, -1]), $this->configuration());

        $this->assertSame(['a', 'c', 'b'], array_map(static fn(ScoredChunk $scored): string => $scored->chunk->id, $result));
        $this->assertSame('ca', $result[0]->chunk->anchor);
        $this->assertSame('Title a', $result[0]->chunk->title);
        $this->assertSame('Contracts', $result[0]->chunk->pageTitle);
        $this->assertSame('http://localhost/contracts#ca', $result[0]->chunk->url);
        $this->assertSame('Content a', $result[0]->chunk->content);
        $this->assertSame(2, $result[0]->chunk->pageUid);
    }

    #[Test]
    public function tunedLexicalQuerySendsQueryFieldsMinimumMatchAndBoost(): void
    {
        $this->stubLexical([]);
        $this->stubVector([]);
        $configuration = new RetrievalConfiguration(
            resultCount: 5,
            minimumScore: 0.0,
            rankConstant: 60,
            vectorTopK: 20,
            queryFields: 'title^2 content',
            minimumMatch: '2<-1 5<75%',
            typeBoosts: ['tx_news_domain_model_news' => 1.5],
        );

        $this->get(RetrievalService::class)->retrieve('Was gibt es Neues auf der Website?', $this->scope([0, -1]), $configuration);

        $lexical = $this->lexicalParameters();
        $this->assertSame(['{!edismax qf=$qf mm=$mm boost=$boost v=$question}'], $lexical['q']);
        $this->assertSame(['Was gibt es Neues auf der Website?'], $lexical['question']);
        $this->assertSame(['title^2 content'], $lexical['qf']);
        $this->assertSame(['2<-1 5<75%'], $lexical['mm']);
        $this->assertSame(["if(termfreq(type,'tx_news_domain_model_news'),1.5,1)"], $lexical['boost']);
    }

    #[Test]
    public function chunksCarryTheirTypeDateAndRanks(): void
    {
        $this->stubLexical([$this->doc('a', 'tx_news_domain_model_news', '2026-03-01T09:15:00Z')]);
        $this->stubVector([$this->doc('b'), $this->doc('a', 'tx_news_domain_model_news', '2026-03-01T09:15:00Z')]);

        $result = $this->get(RetrievalService::class)->retrieve(self::QUESTION, $this->scope([0, -1]), $this->configuration());

        $this->assertSame('a', $result[0]->chunk->id);
        $this->assertSame('tx_news_domain_model_news', $result[0]->chunk->type);
        $this->assertSame('2026-03-01T09:15:00+00:00', $result[0]->chunk->date?->format('c'));
        $this->assertSame([RetrievalService::LEXICAL => 1, RetrievalService::VECTOR => 2], $result[0]->ranks);
        $this->assertSame('pages', $result[1]->chunk->type);
        $this->assertNull($result[1]->chunk->date);
        $lexical = $this->lexicalParameters();
        $this->assertStringContainsString('type', $lexical['fl'][0] ?? '');
        $this->assertStringContainsString('chunkDate_dateS', $lexical['fl'][0] ?? '');
    }

    #[Test]
    public function recencyIsMeasuredFromTheDateOfTheContext(): void
    {
        $this->get(Context::class)->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('2026-12-12T12:00:00Z')));
        $this->stubLexical([]);
        $this->stubVector([$this->doc('old', date: '2025-12-12T12:00:00Z'), $this->doc('new', date: '2026-12-01T12:00:00Z')]);
        $configuration = new RetrievalConfiguration(resultCount: 5, minimumScore: 0.0, rankConstant: 60, vectorTopK: 20, recencyWeight: 1.0, recencyHalfLife: 30);

        $result = $this->get(RetrievalService::class)->retrieve(self::QUESTION, $this->scope([0, -1]), $configuration);

        $this->assertSame(['new', 'old'], array_map(static fn(ScoredChunk $scored): string => $scored->chunk->id, $result));
        $this->assertEqualsWithDelta(1 / 62 / (1 + 11 / 30), $result[0]->score, 1e-9);
    }

    #[Test]
    public function failingVectorQueryFallsBackToTheLexicalResultsAndLogsAWarning(): void
    {
        $this->stubLexical([$this->doc('a'), $this->doc('b')]);
        $this->stub([
            'method' => 'GET',
            'urlPath' => '/solr/core_en/select',
            'queryParameters' => [
                'q' => [
                    'contains' => 'knn_text_to_vector',
                ],
            ],
        ], [
            'status' => 500,
        ]);

        $result = $this->get(RetrievalService::class)->retrieve(self::QUESTION, $this->scope([0, -1]), $this->configuration());

        $this->assertSame(['a', 'b'], array_map(static fn(ScoredChunk $scored): string => $scored->chunk->id, $result));
        $this->assertMatchesRegularExpression('/WARNING.*vector query of Solr core core_en failed/', $this->log());
    }

    #[Test]
    public function noMatchGivesAnEmptyResult(): void
    {
        $this->stubLexical([]);
        $this->stubVector([]);

        $this->assertSame([], $this->get(RetrievalService::class)->retrieve(self::QUESTION, $this->scope([0, -1]), $this->configuration()));
    }

    #[Test]
    public function failingLexicalQueryFailsTheRetrieval(): void
    {
        $this->stubVector([$this->doc('a')]);
        $this->stub([
            'method' => 'GET',
            'urlPath' => '/solr/core_en/select',
            'queryParameters' => [
                'q' => [
                    'contains' => 'edismax',
                ],
            ],
        ], [
            'status' => 500,
        ]);

        $this->expectException(RetrievalFailedException::class);
        $this->expectExceptionCode(1796944237);

        $this->get(RetrievalService::class)->retrieve(self::QUESTION, $this->scope([0, -1]), $this->configuration());
    }

    /**
     * @param list<int> $userGroups
     */
    private function scope(array $userGroups): RetrievalScope
    {
        $mock = (string)getenv('MOCK_BASE_URL');
        return new RetrievalScope(new SolrCore('core_en', $mock . '/solr/core_en/', $mock . '/solr/', '', ''), 'a1b2', $userGroups);
    }

    private function configuration(): RetrievalConfiguration
    {
        return new RetrievalConfiguration(resultCount: 5, minimumScore: 0.0, rankConstant: 60, vectorTopK: 20);
    }

    /**
     * @return array<string, list<string>>
     */
    private function lexicalParameters(): array
    {
        foreach ($this->findRequests('GET', '/solr/core_en/select', 'urlPath') as $request) {
            $parameters = $this->queryParameters($request['url']);
            if (str_contains($parameters['q'][0] ?? '', 'edismax')) {
                return $parameters;
            }
        }
        $this->fail('No lexical query was sent.');
    }

    /**
     * @return array<string, mixed>
     */
    private function doc(string $id, string $type = 'pages', ?string $date = null): array
    {
        return [
            ...($date === null ? [] : ['chunkDate_dateS' => $date]),
            'type' => $type,
            'id' => $id,
            'uid' => 2,
            'chunkAnchor_stringS' => 'c' . $id,
            'title' => 'Title ' . $id,
            'pageTitle_stringS' => 'Contracts',
            'url' => 'http://localhost/contracts#c' . $id,
            'content' => 'Content ' . $id,
        ];
    }

    /**
     * @param list<array<string, mixed>> $docs
     */
    private function stubLexical(array $docs): void
    {
        $this->stubSelect('edismax', $docs);
    }

    /**
     * @param list<array<string, mixed>> $docs
     */
    private function stubVector(array $docs): void
    {
        $this->stubSelect('knn_text_to_vector', $docs);
    }

    /**
     * @param list<array<string, mixed>> $docs
     */
    private function stubSelect(string $queryParser, array $docs): void
    {
        $this->stub([
            'method' => 'GET',
            'urlPath' => '/solr/core_en/select',
            'queryParameters' => [
                'q' => [
                    'contains' => $queryParser,
                ],
            ],
        ], [
            'status' => 200,
            'jsonBody' => [
                'responseHeader' => [
                    'status' => 0,
                ],
                'response' => [
                    'numFound' => count($docs),
                    'start' => 0,
                    'docs' => $docs,
                ],
            ],
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    private function queryParameters(string $url): array
    {
        $parameters = [];
        foreach (explode('&', (string)parse_url($url, PHP_URL_QUERY)) as $pair) {
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $parameters[rawurldecode($name)][] = rawurldecode($value);
        }
        return $parameters;
    }

    private function log(): string
    {
        $log = '';
        foreach (glob(Environment::getVarPath() . '/log/*.log') ?: [] as $file) {
            $log .= (string)file_get_contents($file);
        }
        return $log;
    }
}
