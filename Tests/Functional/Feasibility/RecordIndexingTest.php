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
 * Pins what EXT:solr 14 hands to BeforeDocumentsAreIndexedEvent when it indexes a record of its own index queue
 * configuration, which record chunk sources rely on.
 */
final class RecordIndexingTest extends AbstractFunctionalTestCase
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
        __DIR__ . '/../Fixtures/Extensions/solr_chatbot_record_fixture',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        if ((string)getenv('MOCK_BASE_URL') === '') {
            $this->markTestSkipped('MOCK_BASE_URL is not set; run the suite through Build/Scripts/runTests.sh.');
        }
        $this->resetWireMock();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/RecordSite.csv');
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
        $mock = parse_url((string)getenv('MOCK_BASE_URL'));
        $this->writeSiteConfiguration(
            'records',
            $this->buildSiteConfiguration(1, 'http://localhost/', 'Home', [
                'dependencies' => [
                    'calien/solr-chatbot',
                ],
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
    public function eventCarriesSiteLanguageAndTheProcessedRecordDocument(): void
    {
        $this->assertTrue($this->indexRecord(1));

        $document = $this->recordDocument(1);
        $probe = json_decode((string)($document['chatbotProbe_textS'] ?? ''), true);
        $this->assertIsArray($probe, json_encode($document) ?: '');
        $this->assertSame('tx_solrchatbotfixture_item', $probe['type']);
        $this->assertSame(1, $probe['uid']);
        $this->assertSame('records', $probe['site']);
        $this->assertSame(0, $probe['language']);
        $this->assertSame(1, $probe['documents']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', (string)$probe['created']);
        $this->assertSame('Public item', $document['title'] ?? null);
        $this->assertStringContainsString('/items', (string)($document['url'] ?? ''));
    }

    #[Test]
    public function recordAccessIsTheFrontendGroupOfTheRecordOnly(): void
    {
        $this->assertTrue($this->indexRecord(1));
        $this->assertTrue($this->indexRecord(2));

        $this->assertSame('r:0', $this->recordDocument(1)['access'] ?? null);
        $this->assertSame('r:7', $this->recordDocument(2)['access'] ?? null);
    }

    private function indexRecord(int $uid): bool
    {
        $site = $this->get(SiteRepository::class)->getSiteByRootPageId(1);
        $this->assertNotNull($site);
        $queue = $this->get(Queue::class);
        $queue->updateItem('tx_solrchatbotfixture_item', $uid);
        $items = array_values(array_filter(
            $queue->getItemsToIndex($site),
            static fn($item): bool => $item->getRecordUid() === $uid
        ));
        $this->assertNotEmpty($items, sprintf('The index queue holds no item for record %d.', $uid));
        return $this->get(IndexingService::class)->indexItems($items);
    }

    /**
     * @return array<string, mixed> The record document as sent to Solr
     */
    private function recordDocument(int $uid): array
    {
        foreach ($this->findRequests('POST', '/solr/core_en/update', 'urlPath') as $request) {
            $body = json_decode($request['body'], true);
            foreach (is_array($body) ? $body : [] as $command) {
                $document = is_array($command) ? ($command['doc'] ?? $command) : null;
                if (is_array($document) && ($document['type'] ?? null) === 'tx_solrchatbotfixture_item' && (int)($document['uid'] ?? 0) === $uid) {
                    return $document;
                }
            }
        }
        $this->fail(sprintf('No document of record %d was sent to Solr.', $uid));
    }
}
