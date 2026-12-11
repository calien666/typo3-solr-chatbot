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
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class ContentElementsIndexingTest extends AbstractFunctionalTestCase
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
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ContentElementsSite.csv');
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
            'content',
            $this->buildSiteConfiguration(1, 'http://localhost/', 'Home', [
                'dependencies' => [
                    'calien/solr-chatbot',
                ],
                'settings' => [
                    'solrChatbot' => [
                        'chunking' => [
                            'pageSource' => 'contentElements',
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
    public function everyPageDocumentVariantGetsTheContentElementsOfItsUserGroups(): void
    {
        $site = $this->get(SiteRepository::class)->getSiteByRootPageId(1);
        $this->assertNotNull($site);
        $queue = $this->get(Queue::class);
        $queue->updateItem('pages', 2);

        $this->assertTrue($this->get(IndexingService::class)->indexItems($queue->getItemsToIndex($site)));

        $chunkUpdates = [];
        foreach ($this->findRequests('POST', '/solr/core_en/update', 'urlPath') as $update) {
            if (str_contains($update['url'], 'update.chain=textToVector')) {
                $chunkUpdates[] = str_replace('\\/', '/', $update['body']);
            }
        }
        $this->assertCount(2, $chunkUpdates, 'Expected the chunks of the public and of the group 7 variant.');
        $withMembers = array_values(array_filter($chunkUpdates, static fn(string $body): bool => str_contains($body, 'one month')));
        $this->assertCount(1, $withMembers);
        $this->assertStringContainsString('three months', $withMembers[0]);
        $this->assertStringContainsString('"chunkAnchor_stringS":"c16"', $withMembers[0]);
        foreach ($chunkUpdates as $body) {
            $this->assertStringContainsString('"chunkAnchor_stringS":"c11"', $body);
            $this->assertStringContainsString('/contracts#c11"', $body);
        }
    }
}
