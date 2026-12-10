<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Feasibility;

use ApacheSolrForTypo3\Solr\Domain\Site\SiteRepository;
use ApacheSolrForTypo3\Solr\IndexQueue\IndexingService;
use ApacheSolrForTypo3\Solr\IndexQueue\Queue;
use ApacheSolrForTypo3\Solr\System\Cache\TwoLevelCache;
use ApacheSolrForTypo3\Solr\System\Util\SiteUtility;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use Calien\SolrChatbot\Tests\Functional\WireMockTrait;
use PHPUnit\Framework\Attributes\Test;
use SBUERK\TYPO3\Testing\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Feasibility of change add-chunk-indexing, task 1.1: a middleware inside EXT:solr's indexing middleware captures
 * the rendered page, and a listener on BeforePageDocumentIsProcessedForIndexingEvent reads it.
 */
final class PageHtmlCaptureTest extends AbstractFunctionalTestCase
{
    use SiteBasedTestTrait;
    use WireMockTrait;

    protected const LANGUAGE_PRESETS = [
        'EN' => [
            'id' => 0,
            'title' => 'English',
            'locale' => 'en_US.UTF-8',
        ],
    ];

    protected array $testExtensionsToLoad = [
        'apache-solr-for-typo3/solr',
        'calien/solr-chatbot',
        __DIR__ . '/../../Integration/Fixtures/Extensions/solr_chatbot_indexing_context',
        __DIR__ . '/../Fixtures/Extensions/solr_chatbot_capture_probe',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        if ((string)getenv('MOCK_BASE_URL') === '') {
            $this->markTestSkipped('MOCK_BASE_URL is not set; run the suite through Build/Scripts/runTests.sh.');
        }
        $this->resetWireMock();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/IndexingSite.csv');
        $mock = parse_url((string)getenv('MOCK_BASE_URL'));
        $this->writeSiteConfiguration(
            'indexing',
            $this->buildSiteConfiguration(1, 'http://localhost/', 'Home', [
                'solr_enabled_read' => true,
                'solr_scheme_read' => 'http',
                'solr_host_read' => $mock['host'] ?? '',
                'solr_port_read' => $mock['port'] ?? 80,
                'solr_core_read' => 'core_en',
            ]),
            [$this->buildDefaultLanguageConfiguration('EN', '/')]
        );
    }

    protected function tearDown(): void
    {
        GeneralUtility::makeInstance(TwoLevelCache::class, 'runtime')->flush();
        SiteUtility::reset();
        parent::tearDown();
    }

    #[Test]
    public function listenerReadsTheRenderedPage(): void
    {
        $this->stub([
            'method' => 'POST',
            'urlPath' => '/solr/core_en/update',
        ], [
            'status' => 200,
            'jsonBody' => [
                'responseHeader' => [
                    'status' => 0,
                ],
            ],
        ]);
        $site = $this->get(SiteRepository::class)->getSiteByRootPageId(1);
        $this->assertNotNull($site);
        $queue = $this->get(Queue::class);
        $queue->updateItem('pages', 2);
        $items = $queue->getItemsToIndex($site);
        $this->assertNotEmpty($items);

        $indexed = $this->get(IndexingService::class)->indexItems($items);

        $this->assertTrue($indexed);
        $updates = $this->findRequests('POST', '/solr/core_en/update', 'urlPath');
        $this->assertNotEmpty($updates);
        $this->assertStringContainsString('<div id=\"c11\"><h2>Notice period<\/h2>', $updates[0]['body']);
    }
}
