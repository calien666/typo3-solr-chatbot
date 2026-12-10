<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Report;

use Calien\SolrChatbot\Report\ChunkCoverageStatus;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use Calien\SolrChatbot\Tests\Functional\ChatbotSiteTrait;
use Calien\SolrChatbot\Tests\Functional\WireMockTrait;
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
    public function coreWithPagesWithoutChunksWarnsWithTheirUrls(): void
    {
        $this->writeChatbotSite('http://ollama:11434');
        $this->stubPagesWithoutChunks('core_en', 0, []);
        $this->stubPagesWithoutChunks('core_de', 7, ['http://localhost/de/impressum', 'http://localhost/de/kontakt']);

        $statuses = $this->get(ChunkCoverageStatus::class)->getStatus();

        $this->assertCount(2, $statuses);
        $this->assertSame(ContextualFeedbackSeverity::OK, $this->statusOf($statuses, 'core_en')->getSeverity());
        $german = $this->statusOf($statuses, 'core_de');
        $this->assertSame(ContextualFeedbackSeverity::WARNING, $german->getSeverity());
        $this->assertSame('7', $german->getValue());
        $this->assertStringContainsString('http://localhost/de/impressum', $german->getMessage());
        $this->assertStringContainsString('http://localhost/de/kontakt', $german->getMessage());
    }

    #[Test]
    public function queryAsksOnlyForAFewPageDocumentsOfTheSiteWithoutChunks(): void
    {
        $this->writeChatbotSite('http://ollama:11434');
        $this->stubPagesWithoutChunks('core_en', 0, []);
        $this->stubPagesWithoutChunks('core_de', 0, []);

        $this->get(ChunkCoverageStatus::class)->getStatus();

        $requests = $this->findRequests('GET', '/solr/core_en/select', 'urlPath');
        $this->assertCount(1, $requests);
        $parameters = $this->queryParameters($requests[0]['url']);
        $this->assertSame('lucene', $parameters['defType'][0] ?? null);
        $this->assertSame('5', $parameters['rows'][0] ?? null);
        $this->assertSame('url', $parameters['fl'][0] ?? null);
        $filters = $parameters['fq'] ?? [];
        $this->assertContains('type:pages', $filters);
        $this->assertContains('-isChatbotChunk_boolS:true', $filters);
        $this->assertContains('-_query_:"{!join from=chunkPageDocument_stringS to=id}isChatbotChunk_boolS:true"', $filters);
        $siteHashFilters = preg_grep('/^siteHash:"[0-9a-f]+"$/', $filters);
        $this->assertCount(1, $siteHashFilters ?: []);
    }

    #[Test]
    public function unreachableCoreIsReportedAsAnError(): void
    {
        $this->writeChatbotSite('http://ollama:11434', [], [
            0 => [
                'solr_port_read' => 1,
            ],
        ]);
        $this->stubPagesWithoutChunks('core_de', 0, []);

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
    private function stubPagesWithoutChunks(string $core, int $numFound, array $urls): void
    {
        $this->stub([
            'method' => 'GET',
            'urlPath' => '/solr/' . $core . '/select',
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
