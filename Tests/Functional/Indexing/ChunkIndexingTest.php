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

final class ChunkIndexingTest extends AbstractFunctionalTestCase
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
    ];

    protected function setUp(): void
    {
        parent::setUp();
        if ((string)getenv('MOCK_BASE_URL') === '') {
            $this->markTestSkipped('MOCK_BASE_URL is not set; run the suite through Build/Scripts/runTests.sh.');
        }
        $this->resetWireMock();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/ChunkIndexingSite.csv');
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
    }

    protected function tearDown(): void
    {
        GeneralUtility::makeInstance(TwoLevelCache::class, 'runtime')->flush();
        SiteUtility::reset();
        parent::tearDown();
    }

    #[Test]
    public function chunksOfTheContentElementsAreWrittenThroughTheVectorChain(): void
    {
        $this->writeSite(enabled: true);

        $this->assertTrue($this->indexPage(2));

        $chunkUpdates = $this->updates(withVectorChain: true);
        $this->assertCount(1, $chunkUpdates);
        $chunks = json_decode($chunkUpdates[0]['body'], true);
        $this->assertIsArray($chunks);
        $this->assertSame(['c11', 'c12'], array_column($chunks, 'chunkAnchor_stringS'));
        $this->assertSame([true, true], array_column($chunks, 'isChatbotChunk_boolS'));
        $this->assertSame([2, 2], array_column($chunks, 'uid'));
        $this->assertStringEndsWith('#c11', $chunks[0]['url']);
        $this->assertStringStartsWith('Contracts › Notice period: Notice period', $chunks[0]['vectorContent']);
        $this->assertStringContainsString('Questions?', $chunks[1]['content']);
        $this->assertStringNotContainsString('Footer text', $chunkUpdates[0]['body']);
    }

    #[Test]
    public function chunksCarryTheFieldsOfThePageAfterEXTSolrProcessedThem(): void
    {
        $this->writeSite(enabled: true);

        $this->indexPage(2);

        $chunks = json_decode($this->updates(withVectorChain: true)[0]['body'], true);
        $this->assertIsArray($chunks);
        foreach (['created', 'changed'] as $dateField) {
            $this->assertMatchesRegularExpression('/^\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}:\\d{2}Z$/', (string)$chunks[0][$dateField], $dateField);
        }
        $this->assertSame(['0-1/', '1-1/2/'], $chunks[0]['rootline']);
    }

    #[Test]
    public function staleChunksAreRemovedBeforeTheNewChunksAreWritten(): void
    {
        $this->writeSite(enabled: true);

        $this->indexPage(2);

        $deletes = $this->deletesOfChunks();
        $this->assertCount(1, $deletes);
        $delete = json_decode($deletes[0]['body'], true);
        $this->assertIsArray($delete);
        $this->assertMatchesRegularExpression(
            '#^isChatbotChunk_boolS:true AND chunkPageDocument_stringS:"[0-9a-f]+/pages/2/0/0/0"$#',
            (string)($delete['delete']['query'] ?? '')
        );
        $this->assertLessThan($this->updates(withVectorChain: true)[0]['loggedDate'] + 1, $deletes[0]['loggedDate']);
    }

    #[Test]
    public function disabledChatbotWritesNoChunksAndRemovesOldOnes(): void
    {
        $this->writeSite(enabled: false);

        $this->assertTrue($this->indexPage(2));

        $this->assertSame([], $this->updates(withVectorChain: true));
        $this->assertCount(1, $this->deletesOfChunks());
    }

    #[Test]
    public function refusedChunksLeaveThePageIndexedAndAreLogged(): void
    {
        $this->writeSite(enabled: true);
        $this->stub([
            'method' => 'POST',
            'urlPath' => '/solr/core_en/update',
            'queryParameters' => [
                'update.chain' => [
                    'equalTo' => 'textToVector',
                ],
            ],
        ], [
            'status' => 500,
        ]);

        $this->assertTrue($this->indexPage(2));

        $pageUpdates = array_filter(
            $this->updates(withVectorChain: false),
            static fn(array $update): bool => str_contains(str_replace('\\/', '/', $update['body']), '/pages/2/')
        );
        $this->assertNotEmpty($pageUpdates, 'The page document was not written.');
        $this->assertStringContainsString('Chunks of page 2 were not indexed', $this->errorLog());
    }

    private function writeSite(bool $enabled): void
    {
        $mock = parse_url((string)getenv('MOCK_BASE_URL'));
        $this->writeSiteConfiguration(
            'indexing',
            $this->buildSiteConfiguration(1, 'http://localhost/', 'Home', [
                'dependencies' => [
                    'calien/solr-chatbot',
                ],
                'settings' => [
                    'solrChatbot' => [
                        'enabled' => $enabled,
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

    private function indexPage(int $uid): bool
    {
        $site = $this->get(SiteRepository::class)->getSiteByRootPageId(1);
        $this->assertNotNull($site);
        $queue = $this->get(Queue::class);
        $queue->updateItem('pages', $uid);
        $items = $queue->getItemsToIndex($site);
        $this->assertNotEmpty($items);
        return $this->get(IndexingService::class)->indexItems($items);
    }

    /**
     * @return list<array{url: string, body: string, loggedDate: int}>
     */
    private function updates(bool $withVectorChain): array
    {
        return array_values(array_filter(
            $this->findRequests('POST', '/solr/core_en/update', 'urlPath'),
            static fn(array $update): bool => str_contains($update['url'], 'update.chain=textToVector') === $withVectorChain
        ));
    }

    /**
     * @return list<array{url: string, body: string, loggedDate: int}>
     */
    private function deletesOfChunks(): array
    {
        return array_values(array_filter(
            $this->updates(withVectorChain: false),
            static fn(array $update): bool => str_contains($update['body'], 'isChatbotChunk_boolS:true')
        ));
    }

    private function errorLog(): string
    {
        $log = '';
        foreach (glob(Environment::getVarPath() . '/log/*.log') ?: [] as $file) {
            $log .= (string)file_get_contents($file);
        }
        return $log;
    }
}
