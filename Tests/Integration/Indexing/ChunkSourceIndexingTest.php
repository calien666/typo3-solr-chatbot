<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Integration\Indexing;

use ApacheSolrForTypo3\Solr\Domain\Site\SiteRepository;
use ApacheSolrForTypo3\Solr\GarbageCollector;
use ApacheSolrForTypo3\Solr\IndexQueue\IndexingService;
use ApacheSolrForTypo3\Solr\IndexQueue\Queue;
use ApacheSolrForTypo3\Solr\System\Cache\TwoLevelCache;
use ApacheSolrForTypo3\Solr\System\Util\SiteUtility;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;
use SBUERK\TYPO3\Testing\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Configuration\SiteConfiguration;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Chunks of the contentElements and recordFields sources, written while EXT:solr indexes pages and records into a
 * real Solr 10.0 core, with vectors from Ollama. The page renders its content without any content element markup,
 * so only the content element records can give it chunks.
 */
final class ChunkSourceIndexingTest extends AbstractFunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const LANGUAGE_PRESETS = [
        'EN' => [
            'id' => 0,
            'title' => 'English',
            'locale' => 'en_US.UTF-8',
        ],
    ];

    private const SITE_TYPOSCRIPT = <<<'TYPOSCRIPT'
        config.index_enable = 1
        page = PAGE
        page.10 = CONTENT
        page.10 {
            table = tt_content
            select.orderBy = sorting
            renderObj = TEXT
            renderObj.field = bodytext
        }
        plugin.tx_solr.enabled = 1
        plugin.tx_solr.index.queue.pages = 1
        plugin.tx_solr.index.queue.items = 1
        plugin.tx_solr.index.queue.items {
            type = tx_solrchatbotfixture_item
            fields {
                title = title
                abstract = teaser
                content = SOLR_CONTENT
                content.field = bodytext
                url = TEXT
                url.typolink.parameter = 4
                url.typolink.additionalParams = &item={field:uid}
                url.typolink.additionalParams.insertData = 1
                url.typolink.returnLast = url
            }
            chatbot {
                source = recordFields
                fields = title, teaser, bodytext
                contentElementRelation = content_elements
            }
        }
        TYPOSCRIPT;

    protected array $testExtensionsToLoad = [
        'apache-solr-for-typo3/solr',
        'calien/solr-chatbot',
        __DIR__ . '/../Fixtures/Extensions/solr_chatbot_indexing_context',
        __DIR__ . '/../../Functional/Fixtures/Extensions/solr_chatbot_record_fixture',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        if ((string)getenv('SOLR_HOST') === '' || (string)getenv('OLLAMA_URL') === '') {
            $this->markTestSkipped('SOLR_HOST and OLLAMA_URL are not set; run the suite through Build/Scripts/runTests.sh.');
        }
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SourceSite.csv');
        $this->writeSiteConfiguration(
            'sources',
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
                'solr_host_read' => (string)getenv('SOLR_HOST'),
                'solr_port_read' => (int)getenv('SOLR_PORT'),
            ]),
            [
                array_merge($this->buildDefaultLanguageConfiguration('EN', '/'), [
                    'solr_core_read' => 'core_en',
                ]),
            ]
        );
        file_put_contents($this->instancePath . '/typo3conf/sites/sources/setup.typoscript', self::SITE_TYPOSCRIPT);
        $this->get(SiteConfiguration::class)->siteConfigurationChanged();
        $this->uploadEmbeddingModel('core_en');
        $this->solrRequest('core_en/update?commit=true', 'POST', [
            'json' => [
                'delete' => [
                    'query' => 'type:pages OR type:tx_solrchatbotfixture_item',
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
    public function contentElementsWithoutMarkupBecomeChunksWithAVector(): void
    {
        $this->index('pages', 2);

        $public = $this->chunks('type:pages AND uid:2', '{!typo3access}0,-1');
        $this->assertSame(['c11'], $this->anchors($public), $this->dump($public));
        $this->assertNotSame([], $this->knn('How long is the notice period?', 'isChatbotChunk_boolS:true AND type:pages AND uid:2'));
    }

    #[Test]
    public function groupVariantGetsTheContentElementOfItsGroup(): void
    {
        $this->index('pages', 2);

        $member = $this->chunks('type:pages AND uid:2', '{!typo3access}0,-2,7');
        $this->assertContains('c16', $this->anchors($member), $this->dump($this->chunks('type:pages AND uid:2')));
        $this->assertNotContains('c16', $this->anchors($this->chunks('type:pages AND uid:2', '{!typo3access}0,-1')));
    }

    #[Test]
    public function recordGetsChunksOfItsFieldsAndContentElementsWithAVector(): void
    {
        $this->index('tx_solrchatbotfixture_item', 1);

        $chunks = $this->chunks('type:tx_solrchatbotfixture_item AND uid:1', '{!typo3access}0,-1');
        $this->assertNotSame([], $chunks, 'Record 1 has no chunks.');
        $this->assertStringContainsString('one month notice', implode(' ', array_column($chunks, 'content')), $this->dump($chunks));
        $this->assertStringContainsString('law on notice periods', implode(' ', array_column($chunks, 'content')), $this->dump($chunks));
        foreach ($chunks as $chunk) {
            $this->assertStringContainsString('item=1', (string)$chunk['url']);
        }
        $this->assertNotSame([], $this->knn('When does the new notice period start?', 'isChatbotChunk_boolS:true AND type:tx_solrchatbotfixture_item'));
    }

    #[Test]
    public function deletedRecordLosesItsChunks(): void
    {
        $this->index('tx_solrchatbotfixture_item', 1);
        $this->assertNotSame([], $this->chunks('type:tx_solrchatbotfixture_item AND uid:1'), 'Record 1 has no chunks to delete.');
        $this->get(ConnectionPool::class)->getConnectionForTable('tx_solrchatbotfixture_item')->update(
            'tx_solrchatbotfixture_item',
            [
                'deleted' => 1,
            ],
            [
                'uid' => 1,
            ]
        );

        GeneralUtility::makeInstance(GarbageCollector::class)->collectGarbage('tx_solrchatbotfixture_item', 1);

        $this->commit();
        $this->assertSame([], $this->chunks('type:tx_solrchatbotfixture_item AND uid:1'));
    }

    private function index(string $table, int $uid): void
    {
        $site = $this->get(SiteRepository::class)->getSiteByRootPageId(1);
        $this->assertNotNull($site);
        $queue = $this->get(Queue::class);
        $queue->updateItem($table, $uid);
        $items = $queue->getItems($table, $uid);
        $this->assertNotEmpty($items, sprintf('The index queue holds no item for %s %d.', $table, $uid));
        $this->assertTrue($this->get(IndexingService::class)->indexItems($items), 'EXT:solr reported a failed indexing run.');
        $this->commit();
    }

    private function commit(): void
    {
        $this->solrRequest('core_en/update?commit=true', 'POST', ['json' => []]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function chunks(string $query, string $filter = ''): array
    {
        $parameters = [
            'defType' => 'lucene',
            'fl' => 'id,chunkAnchor_stringS,access,content,url',
            'rows' => 100,
            'sort' => 'chunkAnchor_stringS asc',
            'q' => 'isChatbotChunk_boolS:true AND ' . $query,
        ];
        if ($filter !== '') {
            $parameters['fq'] = $filter;
        }
        $result = $this->solrRequest('core_en/select?' . http_build_query($parameters));
        $docs = [];
        foreach ($result['response']['docs'] ?? [] as $doc) {
            $docs[] = (array)$doc;
        }
        return $docs;
    }

    /**
     * @param list<array<string, mixed>> $chunks
     * @return list<string>
     */
    private function anchors(array $chunks): array
    {
        $anchors = [];
        foreach ($chunks as $chunk) {
            $anchors[] = (string)($chunk['chunkAnchor_stringS'] ?? '');
        }
        return array_values(array_unique($anchors));
    }

    /**
     * @param list<array<string, mixed>> $chunks
     */
    private function dump(array $chunks): string
    {
        return (string)json_encode($chunks, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return list<string>
     */
    private function knn(string $question, string $filter): array
    {
        $result = $this->solrRequest('core_en/select?' . http_build_query([
            'defType' => 'lucene',
            'fl' => 'id',
            'fq' => $filter,
            'q' => '{!knn_text_to_vector model=language-models f=vector topK=10}' . $question,
        ]));
        $ids = [];
        foreach ($result['response']['docs'] ?? [] as $doc) {
            $ids[] = (string)($doc['id'] ?? '');
        }
        return $ids;
    }

    private function uploadEmbeddingModel(string $core): void
    {
        $requestFactory = $this->get(RequestFactory::class);
        $requestFactory->request($this->solrUrl($core . '/schema/text-to-vector-model-store/language-models'), 'DELETE', [
            'http_errors' => false,
        ]);
        $requestFactory->request($this->solrUrl($core . '/schema/text-to-vector-model-store'), 'PUT', [
            'json' => [
                'class' => 'dev.langchain4j.model.openai.OpenAiEmbeddingModel',
                'name' => 'language-models',
                'params' => [
                    'baseUrl' => getenv('OLLAMA_URL') . '/v1',
                    'apiKey' => 'ollama',
                    'modelName' => getenv('OLLAMA_EMBEDDING_MODEL'),
                    'timeout' => 60,
                    'maxRetries' => 1,
                ],
            ],
        ]);
        $requestFactory->request($this->solrUrl('admin/cores?action=RELOAD&core=' . $core));
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function solrRequest(string $path, string $method = 'GET', array $options = []): array
    {
        $response = $this->get(RequestFactory::class)->request($this->solrUrl($path), $method, $options);
        $decoded = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);
        return $decoded;
    }

    private function solrUrl(string $path): string
    {
        return sprintf('http://%s:%s/solr/%s', getenv('SOLR_HOST'), getenv('SOLR_PORT'), $path);
    }
}
