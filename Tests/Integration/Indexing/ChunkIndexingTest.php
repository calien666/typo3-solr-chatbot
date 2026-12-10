<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Integration\Indexing;

use ApacheSolrForTypo3\Solr\Domain\Site\SiteRepository;
use ApacheSolrForTypo3\Solr\GarbageCollector;
use ApacheSolrForTypo3\Solr\IndexQueue\IndexingService;
use ApacheSolrForTypo3\Solr\IndexQueue\Queue;
use ApacheSolrForTypo3\Solr\System\Cache\TwoLevelCache;
use ApacheSolrForTypo3\Solr\System\Util\SiteUtility;
use Calien\SolrChatbot\Domain\OverviewSelection;
use Calien\SolrChatbot\Overview\IndexOverviewService;
use Calien\SolrChatbot\Report\ChunkCoverageStatus;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;
use SBUERK\TYPO3\Testing\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Configuration\SiteConfiguration;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Chunks written while EXT:solr indexes pages into real Solr 10.0 cores, with vectors from Ollama. The page renders
 * its tt_content records, so content elements can be changed between indexing runs. The site TypoScript lives next
 * to the site configuration, because a sys_template record with "clear" would drop the TypoScript of sets.
 */
final class ChunkIndexingTest extends AbstractFunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const LANGUAGE_PRESETS = [
        'EN' => [
            'id' => 0,
            'title' => 'English',
            'locale' => 'en_US.UTF-8',
        ],
        'DE' => [
            'id' => 1,
            'title' => 'Deutsch',
            'locale' => 'de_DE.UTF-8',
        ],
    ];

    private const SITE_TYPOSCRIPT = <<<'TYPOSCRIPT'
        config.index_enable = 1
        page = PAGE
        page.10 = CONTENT
        page.10 {
            table = tt_content
            select.orderBy = sorting
            wrap = <!--TYPO3SEARCH_begin-->|<!--TYPO3SEARCH_end-->
            renderObj = CASE
            renderObj {
                key.field = frame_class
                default = COA
                default {
                    stdWrap.dataWrap = <div id="c{field:uid}">|</div>
                    5 = TEXT
                    5.dataWrap = <a id="c{field:_LOCALIZED_UID}"></a>
                    5.if.isTrue.field = _LOCALIZED_UID
                    10 = TEXT
                    10.field = header
                    10.wrap = <header><h2>|</h2></header>
                    20 = TEXT
                    20.field = bodytext
                    20.wrap = <p>|</p>
                }
                none < .default
                none {
                    stdWrap.dataWrap >
                    1 = TEXT
                    1.dataWrap = <a id="c{field:uid}"></a>
                }
            }
        }
        plugin.tx_solr.enabled = 1
        plugin.tx_solr.index.queue.pages = 1
        TYPOSCRIPT;

    protected array $testExtensionsToLoad = [
        'apache-solr-for-typo3/solr',
        'calien/solr-chatbot',
        __DIR__ . '/../Fixtures/Extensions/solr_chatbot_indexing_context',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        if ((string)getenv('SOLR_HOST') === '' || (string)getenv('OLLAMA_URL') === '') {
            $this->markTestSkipped('SOLR_HOST and OLLAMA_URL are not set; run the suite through Build/Scripts/runTests.sh.');
        }
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ChunkSite.csv');
        $this->writeSiteConfiguration(
            'chunks',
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
                'solr_host_read' => (string)getenv('SOLR_HOST'),
                'solr_port_read' => (int)getenv('SOLR_PORT'),
            ]),
            [
                array_merge($this->buildDefaultLanguageConfiguration('EN', '/'), [
                    'solr_core_read' => 'core_en',
                ]),
                array_merge($this->buildLanguageConfiguration('DE', '/de/'), [
                    'solr_core_read' => 'core_de',
                ]),
            ]
        );
        file_put_contents($this->instancePath . '/typo3conf/sites/chunks/setup.typoscript', self::SITE_TYPOSCRIPT);
        $this->get(SiteConfiguration::class)->siteConfigurationChanged();
        foreach (['core_en', 'core_de'] as $core) {
            $this->uploadEmbeddingModel($core);
            $this->solrRequest($core . '/update?commit=true', 'POST', [
                'json' => [
                    'delete' => [
                        'query' => 'type:pages',
                    ],
                ],
            ]);
        }
    }

    protected function tearDown(): void
    {
        GeneralUtility::makeInstance(TwoLevelCache::class, 'runtime')->flush();
        SiteUtility::reset();
        parent::tearDown();
    }

    #[Test]
    public function everyPublicContentElementBecomesAChunkWithAVector(): void
    {
        $this->indexPage(2);

        $public = $this->chunks('core_en', 'uid:2', '{!typo3access}0,-1');
        $this->assertSame(['c11', 'c13'], $this->anchors($public), $this->dump($public));
        $similar = $this->knn('core_en', 'How long is the notice period?', 'isChatbotChunk_boolS:true AND uid:2');
        $this->assertNotSame([], $similar, 'No chunk of page 2 has a vector.');
    }

    #[Test]
    public function onlyChunksHaveVectors(): void
    {
        $this->indexPage(2);

        $pages = $this->solrRequest('core_en/select?defType=lucene&fl=id&rows=0&q=' . rawurlencode('type:pages AND -isChatbotChunk_boolS:true'));
        $this->assertGreaterThan(0, $pages['response']['numFound'], 'Page 2 itself was not indexed.');
        $this->assertSame([], $this->knn('core_en', 'How long is the notice period?', 'type:pages AND -isChatbotChunk_boolS:true'));
    }

    #[Test]
    public function changedContentElementReplacesItsChunk(): void
    {
        $this->indexPage(2);
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')->update(
            'tt_content',
            [
                'bodytext' => 'The notice period of the contract is six weeks to the end of a month.',
            ],
            [
                'uid' => 11,
            ]
        );

        $this->indexPage(2);

        $chunks = $this->chunks('core_en', 'uid:2 AND chunkAnchor_stringS:c11');
        $this->assertNotSame([], $chunks);
        foreach ($chunks as $chunk) {
            $this->assertStringContainsString('six weeks', (string)$chunk['content']);
            $this->assertStringNotContainsString('three months', (string)$chunk['content']);
        }
    }

    #[Test]
    public function deletedContentElementLeavesNoChunk(): void
    {
        $this->indexPage(2);
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')->update(
            'tt_content',
            [
                'deleted' => 1,
            ],
            [
                'uid' => 13,
            ]
        );

        $this->indexPage(2);

        $chunks = $this->chunks('core_en', 'uid:2');
        $this->assertNotContains('c13', $this->anchors($chunks), $this->dump($chunks));
        $this->assertContains('c11', $this->anchors($chunks), $this->dump($chunks));
    }

    #[Test]
    public function deletedPageLeavesNoChunk(): void
    {
        $this->indexPage(2);
        $this->assertNotSame([], $this->chunks('core_en', 'uid:2'), 'Page 2 has no chunks to delete.');
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update(
            'pages',
            [
                'deleted' => 1,
            ],
            [
                'uid' => 2,
            ]
        );

        GeneralUtility::makeInstance(GarbageCollector::class)->collectGarbage('pages', 2);

        $this->commit('core_en');
        $this->assertSame([], $this->chunks('core_en', 'uid:2'));
    }

    #[Test]
    public function chunksOfARestrictedPageCarryItsAccess(): void
    {
        $this->indexPage(4);

        $page = $this->solrRequest('core_en/select?defType=lucene&fl=access&q=' . rawurlencode('type:pages AND uid:4 AND -isChatbotChunk_boolS:true'));
        $this->assertSame(1, $page['response']['numFound'], 'Page 4 was not indexed.');
        $chunks = $this->chunks('core_en', 'uid:4');
        $this->assertNotSame([], $chunks, 'Page 4 has no chunks.');
        foreach ($chunks as $chunk) {
            $this->assertSame($page['response']['docs'][0]['access'], $chunk['access']);
        }
        $this->assertSame([], $this->chunks('core_en', 'uid:4', '{!typo3access}0,-1'));
    }

    #[Test]
    public function restrictedContentElementKeepsThePublicChunks(): void
    {
        $this->indexPage(2);

        $anonymous = $this->chunks('core_en', 'uid:2', '{!typo3access}0,-1');
        $this->assertContains('c11', $this->anchors($anonymous), $this->dump($this->chunks('core_en', 'uid:2')));
        $this->assertNotContains('c12', $this->anchors($anonymous));
        $member = $this->chunks('core_en', 'uid:2', '{!typo3access}0,-1,1');
        $this->assertContains('c12', $this->anchors($member), $this->dump($this->chunks('core_en', 'uid:2')));
    }

    #[Test]
    public function translatedPageWritesItsChunksToItsCore(): void
    {
        $this->indexPage(2);

        $german = $this->chunks('core_de', 'uid:2', '{!typo3access}0,-1');
        $this->assertNotSame([], $german, 'The German translation has no chunks.');
        $this->assertStringContainsString('Kündigungsfrist', implode(' ', array_map(static fn(array $chunk): string => (string)$chunk['content'], $german)));
        $english = $this->chunks('core_en', 'uid:2');
        $this->assertStringNotContainsString('Kündigungsfrist', implode(' ', array_map(static fn(array $chunk): string => (string)$chunk['content'], $english)));
    }

    #[Test]
    public function elementsWithFrameNoneGetChunksInEveryLanguage(): void
    {
        $this->indexPage(6);

        $english = $this->chunks('core_en', 'uid:6');
        $this->assertSame(['c61', 'c62'], $this->anchors($english), $this->dump($english));
        $this->assertStringContainsString('Monday to Friday', (string)$english[0]['content']);
        $this->assertStringContainsString('free of charge', (string)$english[1]['content']);
        $german = $this->chunks('core_de', 'uid:6');
        $this->assertSame(['c61'], $this->anchors($german), $this->dump($german));
        $this->assertStringContainsString('Montag bis Freitag', (string)$german[0]['content']);
    }

    #[Test]
    public function translatedElementWithFrameKeepsItsWrapperAnchor(): void
    {
        $this->indexPage(2);

        $german = $this->chunks('core_de', 'uid:2');
        $this->assertContains('c11', $this->anchors($german), $this->dump($german));
        $this->assertNotContains('c21', $this->anchors($german), $this->dump($german));
    }

    #[Test]
    public function overviewListsTheChunksOfEveryPageDocument(): void
    {
        $this->indexPage(2);
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('chunks');

        $overview = $this->get(IndexOverviewService::class)->page($site, new OverviewSelection(2, 0, '', 1, 1));

        $this->assertNotNull($overview);
        $this->assertSame('core_en', $overview->coreName);
        $this->assertCount(2, $overview->documents, $this->dump($this->chunks('core_en', 'uid:2')));
        $anchorsByAccess = [];
        foreach ($overview->documents as $item) {
            $this->assertNotSame([], $item->document->access);
            $anchorsByAccess[implode(',', $item->document->access)] = array_map(static fn($chunk): string => $chunk->anchor, $item->chunks->chunks);
            $this->assertSame(count($item->chunks->chunks), $item->chunks->total);
        }
        $this->assertCount(2, $anchorsByAccess, 'Both page documents have the same access.');
        $withMemberChunk = array_filter($anchorsByAccess, static fn(array $anchors): bool => in_array('c12', $anchors, true));
        $this->assertCount(1, $withMemberChunk, json_encode($anchorsByAccess, JSON_THROW_ON_ERROR));
        foreach ($anchorsByAccess as $anchors) {
            $this->assertContains('c11', $anchors);
        }
    }

    #[Test]
    public function pageWithoutContentElementsIsReportedAsPageWithoutChunks(): void
    {
        $this->indexPage(2);
        $this->indexPage(5);

        $english = null;
        foreach ($this->get(ChunkCoverageStatus::class)->getStatus() as $status) {
            if (str_contains($status->getTitle(), 'core_en')) {
                $english = $status;
            }
        }

        $this->assertNotNull($english, 'No chunk status for core_en.');
        $this->assertSame(ContextualFeedbackSeverity::INFO, $english->getSeverity(), $english->getMessage());
        $this->assertSame('1', $english->getValue(), $english->getMessage());
        $this->assertStringContainsString('/empty', $english->getMessage());
        $this->assertStringNotContainsString('/contracts', $english->getMessage());
    }

    private function indexPage(int $uid): void
    {
        $site = $this->get(SiteRepository::class)->getSiteByRootPageId(1);
        $this->assertNotNull($site);
        $queue = $this->get(Queue::class);
        $queue->updateItem('pages', $uid);
        $items = $queue->getItems('pages', $uid);
        $this->assertNotEmpty($items, sprintf('The index queue holds no item for page %d.', $uid));
        $this->assertTrue($this->get(IndexingService::class)->indexItems($items), 'EXT:solr reported a failed indexing run.');
        $this->commit('core_en');
        $this->commit('core_de');
    }

    private function commit(string $core): void
    {
        $this->solrRequest($core . '/update?commit=true', 'POST', ['json' => []]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function chunks(string $core, string $query, string $filter = ''): array
    {
        $parameters = [
            'defType' => 'lucene',
            'fl' => 'id,chunkAnchor_stringS,chunkPageDocument_stringS,access,content',
            'rows' => 100,
            'sort' => 'chunkAnchor_stringS asc',
            'q' => 'isChatbotChunk_boolS:true AND ' . $query,
        ];
        if ($filter !== '') {
            $parameters['fq'] = $filter;
        }
        $result = $this->solrRequest($core . '/select?' . http_build_query($parameters));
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
    private function knn(string $core, string $question, string $filter): array
    {
        $result = $this->solrRequest($core . '/select?' . http_build_query([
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
