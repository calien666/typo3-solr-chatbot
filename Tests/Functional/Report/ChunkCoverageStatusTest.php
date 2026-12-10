<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Report;

use Calien\SolrChatbot\Report\ChunkCoverageStatus;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use Calien\SolrChatbot\Tests\Functional\ChatbotSiteTrait;
use Calien\SolrChatbot\Tests\Functional\WireMockTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Status;

final class ChunkCoverageStatusTest extends AbstractFunctionalTestCase
{
    use ChatbotSiteTrait;
    use WireMockTrait;

    protected function setUp(): void
    {
        parent::setUp();
        if ((string)getenv('MOCK_BASE_URL') === '') {
            $this->markTestSkipped('MOCK_BASE_URL is not set; run the suite through Build/Scripts/runTests.sh.');
        }
        $this->resetWireMock();
    }

    protected function tearDown(): void
    {
        $this->resetSolrCaches();
        parent::tearDown();
    }

    #[Test]
    #[DataProvider('coverageDataProvider')]
    public function severityDependsOnTheShareOfPagesWithChunks(int $pageDocuments, int $pagesWithoutChunks, ContextualFeedbackSeverity $expectedSeverity): void
    {
        $this->writeChatbotSite('http://ollama:11434');
        $this->stubCore('core_en', 40, 0, []);
        $this->stubCore('core_de', $pageDocuments, $pagesWithoutChunks, ['http://localhost/de/impressum', 'http://localhost/de/kontakt']);

        $statuses = $this->get(ChunkCoverageStatus::class)->getStatus();

        $this->assertCount(2, $statuses);
        $this->assertSame(ContextualFeedbackSeverity::OK, $this->statusOf($statuses, 'core_en')->getSeverity());
        $german = $this->statusOf($statuses, 'core_de');
        $this->assertSame($expectedSeverity, $german->getSeverity());
        $this->assertSame((string)$pagesWithoutChunks, $german->getValue());
        $this->assertStringContainsString('http://localhost/de/impressum', $german->getMessage());
        $this->assertStringContainsString('http://localhost/de/kontakt', $german->getMessage());
    }

    public static function coverageDataProvider(): \Generator
    {
        yield 'some pages without text' => [
            'pageDocuments' => 40,
            'pagesWithoutChunks' => 3,
            'expectedSeverity' => ContextualFeedbackSeverity::INFO,
        ];
        yield 'just above a tenth of the pages with chunks' => [
            'pageDocuments' => 40,
            'pagesWithoutChunks' => 35,
            'expectedSeverity' => ContextualFeedbackSeverity::INFO,
        ];
        yield 'a tenth of the pages with chunks' => [
            'pageDocuments' => 40,
            'pagesWithoutChunks' => 36,
            'expectedSeverity' => ContextualFeedbackSeverity::WARNING,
        ];
        yield 'no page with chunks' => [
            'pageDocuments' => 40,
            'pagesWithoutChunks' => 40,
            'expectedSeverity' => ContextualFeedbackSeverity::WARNING,
        ];
    }

    #[Test]
    #[DataProvider('linkDataProvider')]
    public function pagesWithoutChunksLinkToTheOverviewOfTheSiteRoot(int $pagesWithoutChunks): void
    {
        $this->writeChatbotSite('http://ollama:11434');
        $this->stubCore('core_en', 0, 0, []);
        $this->stubCore('core_de', 40, $pagesWithoutChunks, ['http://localhost/de/a?x=1&y=<2>']);

        $message = $this->statusOf($this->get(ChunkCoverageStatus::class)->getStatus(), 'core_de')->getMessage();

        $this->assertMatchesRegularExpression('#<a href="[^"]*/module/searchbackend/chatbot\?[^"]*id=1[^"]*">#', $message);
        $this->assertStringContainsString('http://localhost/de/a?x=1&amp;y=&lt;2&gt;', $message);
        $this->assertStringNotContainsString('<2>', $message);
    }

    public static function linkDataProvider(): \Generator
    {
        yield 'information' => [
            'pagesWithoutChunks' => 3,
        ];
        yield 'warning' => [
            'pagesWithoutChunks' => 40,
        ];
    }

    #[Test]
    public function coverageWithoutGapsHasNoLink(): void
    {
        $this->writeChatbotSite('http://ollama:11434');
        $this->stubCore('core_en', 0, 0, []);
        $this->stubCore('core_de', 40, 0, []);

        $message = $this->statusOf($this->get(ChunkCoverageStatus::class)->getStatus(), 'core_de')->getMessage();

        $this->assertStringNotContainsString('<a ', $message);
    }

    #[Test]
    public function coreWithoutPagesIsOk(): void
    {
        $this->writeChatbotSite('http://ollama:11434');
        $this->stubCore('core_en', 0, 0, []);
        $this->stubCore('core_de', 0, 0, []);

        $statuses = $this->get(ChunkCoverageStatus::class)->getStatus();

        $this->assertSame(ContextualFeedbackSeverity::OK, $this->statusOf($statuses, 'core_en')->getSeverity());
    }

    #[Test]
    public function queriesCountThePagesAndAskOnlyForAFewPagesWithoutChunks(): void
    {
        $this->writeChatbotSite('http://ollama:11434');
        $this->stubCore('core_en', 0, 0, []);
        $this->stubCore('core_de', 0, 0, []);

        $this->get(ChunkCoverageStatus::class)->getStatus();

        $requests = $this->findRequests('GET', '/solr/core_en/select', 'urlPath');
        $this->assertCount(2, $requests);
        $byRows = [];
        foreach ($requests as $request) {
            $parameters = $this->queryParameters($request['url']);
            $byRows[$parameters['rows'][0] ?? ''] = $parameters;
        }
        ksort($byRows);
        $this->assertSame(['0', '5'], array_map('strval', array_keys($byRows)));
        foreach ($byRows as $parameters) {
            $this->assertSame('lucene', $parameters['defType'][0] ?? null);
            $filters = $parameters['fq'] ?? [];
            $this->assertContains('type:pages', $filters);
            $this->assertContains('-isChatbotChunk_boolS:true', $filters);
            $this->assertCount(1, preg_grep('/^siteHash:"[0-9a-f]+"$/', $filters) ?: []);
        }
        $this->assertNotContains('-_query_:"{!join from=chunkPageDocument_stringS to=id}isChatbotChunk_boolS:true"', $byRows[0]['fq'] ?? []);
        $this->assertSame('url', $byRows[5]['fl'][0] ?? null);
        $this->assertContains('-_query_:"{!join from=chunkPageDocument_stringS to=id}isChatbotChunk_boolS:true"', $byRows[5]['fq'] ?? []);
    }

    #[Test]
    public function unreachableCoreIsReportedAsAnError(): void
    {
        $this->writeChatbotSite('http://ollama:11434', [], [
            0 => [
                'solr_port_read' => 1,
            ],
        ]);
        $this->stubCore('core_de', 0, 0, []);

        $statuses = $this->get(ChunkCoverageStatus::class)->getStatus();

        $this->assertSame(ContextualFeedbackSeverity::ERROR, $this->statusOf($statuses, 'core_en')->getSeverity());
        $this->assertSame(ContextualFeedbackSeverity::OK, $this->statusOf($statuses, 'core_de')->getSeverity());
    }

    #[Test]
    public function siteWithTheChatbotDisabledHasNoStatus(): void
    {
        $this->writeChatbotSite('http://ollama:11434', [
            'settings' => [
                'solrChatbot' => [
                    'enabled' => false,
                ],
            ],
        ]);

        $this->assertSame([], $this->get(ChunkCoverageStatus::class)->getStatus());
        $this->assertSame([], $this->findRequests('GET', '/solr/core_en/select', 'urlPath'));
    }

    /**
     * @param list<string> $urls
     */
    private function stubCore(string $core, int $pageDocuments, int $pagesWithoutChunks, array $urls): void
    {
        $this->stubSelect($core, '0', $pageDocuments, []);
        $this->stubSelect($core, '5', $pagesWithoutChunks, $urls);
    }

    /**
     * @param list<string> $urls
     */
    private function stubSelect(string $core, string $rows, int $numFound, array $urls): void
    {
        $this->stub([
            'method' => 'GET',
            'urlPath' => '/solr/' . $core . '/select',
            'queryParameters' => [
                'rows' => [
                    'equalTo' => $rows,
                ],
            ],
        ], [
            'status' => 200,
            'jsonBody' => [
                'responseHeader' => [
                    'status' => 0,
                ],
                'response' => [
                    'numFound' => $numFound,
                    'start' => 0,
                    'docs' => array_map(static fn(string $url): array => ['url' => $url], $urls),
                ],
            ],
        ]);
    }

    /**
     * @param array<Status> $statuses
     */
    private function statusOf(array $statuses, string $core): Status
    {
        foreach ($statuses as $status) {
            if (str_contains($status->getTitle(), $core)) {
                return $status;
            }
        }
        $this->fail(sprintf('No status for core %s.', $core));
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
}
