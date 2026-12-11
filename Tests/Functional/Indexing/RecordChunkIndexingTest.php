<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Indexing;

use ApacheSolrForTypo3\Solr\Domain\Site\SiteRepository;
use ApacheSolrForTypo3\Solr\IndexQueue\IndexingService;
use ApacheSolrForTypo3\Solr\IndexQueue\Queue;
use ApacheSolrForTypo3\Solr\System\Cache\TwoLevelCache;
use ApacheSolrForTypo3\Solr\System\Util\SiteUtility;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use Calien\SolrChatbot\Tests\Functional\WireMockTrait;
use PHPUnit\Framework\Attributes\Test;
use SBUERK\TYPO3\Testing\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class RecordChunkIndexingTest extends AbstractFunctionalTestCase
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
        $this->importCSVDataSet(__DIR__ . '/Fixtures/RecordChunkSite.csv');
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
                'settings' => [
                    'solrChatbot' => [
                        'chunking' => [
                            'minimumLength' => 20,
                        ],
                    ],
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
    public function recordGetsChunksWithTheUrlOfItsDetailPageAndItsMetadata(): void
    {
        $this->assertTrue($this->indexRecord('items', 1));

        $chunks = $this->chunkUpdates();
        $this->assertCount(1, $chunks);
        $this->assertStringContainsString('one month notice', $chunks[0]);
        $this->assertStringContainsString('The law changed in 2026', $chunks[0]);
        $this->assertStringNotContainsString('Details for members', $chunks[0]);
        $this->assertStringContainsString('"type":"tx_solrchatbotfixture_item"', $chunks[0]);
        $this->assertStringContainsString('"access":"r:0"', $chunks[0]);
        $this->assertStringContainsString('"category_stringM":"Contracts"', $chunks[0]);
        $this->assertMatchesRegularExpression('~"url":"[^"]*/items\?[^"]*item=1[^"#]*"~', $chunks[0]);
        $this->assertStringContainsString('"pageTitle_stringS":"New notice periods"', $chunks[0]);
    }

    #[Test]
    public function recordOfAUserGroupGetsTheContentElementsOfThatGroup(): void
    {
        $this->assertTrue($this->indexRecord('items', 3));

        $chunks = $this->chunkUpdates();
        $this->assertCount(1, $chunks);
        $this->assertStringContainsString('discount applies from January', $chunks[0]);
        $this->assertStringContainsString('"access":"r:7"', $chunks[0]);
    }

    #[Test]
    public function recordWithoutMappingGetsNoChunks(): void
    {
        $this->assertTrue($this->indexRecord('unmapped', 4));

        $this->assertSame([], $this->chunkUpdates());
        $this->assertStringContainsString('Unmapped item', $this->allUpdates());
        $this->assertStringNotContainsString('isChatbotChunk_boolS', $this->allUpdates());
    }

    #[Test]
    public function unknownSourceIsLoggedAndTheRecordStaysIndexed(): void
    {
        $this->assertTrue($this->indexRecord('custom', 5));

        $this->assertSame([], $this->chunkUpdates());
        $this->assertStringContainsString('Custom item', $this->allUpdates());
        $this->assertMatchesRegularExpression('/ERROR.*Chunk source "unknownSource" of tx_solrchatbotfixture_item 5 is not registered/', $this->log());
    }

    private function indexRecord(string $configuration, int $uid): bool
    {
        $site = $this->get(SiteRepository::class)->getSiteByRootPageId(1);
        $this->assertNotNull($site);
        $queue = $this->get(Queue::class);
        $queue->updateItem('tx_solrchatbotfixture_item', $uid);
        $items = array_values(array_filter(
            $queue->getItemsToIndex($site),
            static fn($item): bool => $item->getRecordUid() === $uid && $item->getIndexingConfigurationName() === $configuration
        ));
        $this->assertCount(1, $items, sprintf('The index queue holds no %s item for record %d.', $configuration, $uid));
        return $this->get(IndexingService::class)->indexItems($items);
    }

    /**
     * @return list<string>
     */
    private function chunkUpdates(): array
    {
        $bodies = [];
        foreach ($this->findRequests('POST', '/solr/core_en/update', 'urlPath') as $update) {
            if (str_contains($update['url'], 'update.chain=textToVector')) {
                $bodies[] = str_replace('\\/', '/', $update['body']);
            }
        }
        return $bodies;
    }

    private function allUpdates(): string
    {
        $bodies = '';
        foreach ($this->findRequests('POST', '/solr/core_en/update', 'urlPath') as $update) {
            $bodies .= $update['body'];
        }
        return $bodies;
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
