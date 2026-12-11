<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Integration\Retrieval;

use ApacheSolrForTypo3\Solr\Domain\Site\SiteHashService;
use ApacheSolrForTypo3\Solr\Domain\Site\SiteRepository;
use ApacheSolrForTypo3\Solr\IndexQueue\IndexingService;
use ApacheSolrForTypo3\Solr\IndexQueue\Queue;
use ApacheSolrForTypo3\Solr\System\Cache\TwoLevelCache;
use ApacheSolrForTypo3\Solr\System\Util\SiteUtility;
use Calien\SolrChatbot\Chat\ChatService;
use Calien\SolrChatbot\Domain\ChatbotConfiguration;
use Calien\SolrChatbot\Domain\ChatConfiguration;
use Calien\SolrChatbot\Domain\ChatRequest;
use Calien\SolrChatbot\Domain\ChatSettings;
use Calien\SolrChatbot\Domain\RetrievalConfiguration;
use Calien\SolrChatbot\Domain\RetrievalScope;
use Calien\SolrChatbot\Domain\ScoredChunk;
use Calien\SolrChatbot\Retrieval\RetrievalService;
use Calien\SolrChatbot\Solr\SolrCoreResolver;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;
use SBUERK\TYPO3\Testing\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Configuration\SiteConfiguration;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Retrieval and answers against real Solr 10.0 cores, Ollama embeddings and an Ollama chat model. Sites "a" and "b" share core_en; their pages render
 * their tt_content records.
 */
final class RetrievalTest extends AbstractFunctionalTestCase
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
            wrap = <!--TYPO3SEARCH_begin-->|<!--TYPO3SEARCH_end-->
            renderObj = COA
            renderObj {
                stdWrap.dataWrap = <div id="c{field:uid}">|</div>
                10 = TEXT
                10.field = header
                10.wrap = <h2>|</h2>
                20 = TEXT
                20.field = bodytext
                20.wrap = <p>|</p>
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
        $this->importCSVDataSet(__DIR__ . '/Fixtures/TwoSites.csv');
        $this->writeSite('a', 1, 'http://localhost/');
        $this->writeSite('b', 10, 'http://localhost/b/');
        $this->get(SiteConfiguration::class)->siteConfigurationChanged();
        $this->uploadEmbeddingModel();
        $this->solrRequest('core_en/update?commit=true', 'POST', [
            'json' => [
                'delete' => [
                    'query' => 'type:pages',
                ],
            ],
        ]);
        $this->indexPages([2, 4, 11]);
    }

    protected function tearDown(): void
    {
        GeneralUtility::makeInstance(TwoLevelCache::class, 'runtime')->flush();
        SiteUtility::reset();
        parent::tearDown();
    }

    #[Test]
    public function bothSitesHaveChunksInTheSharedCore(): void
    {
        foreach (['a' => 4, 'b' => 1] as $identifier => $expectedChunks) {
            $site = $this->get(SiteFinder::class)->getSiteByIdentifier($identifier);
            $siteHash = $this->get(SiteHashService::class)->getSiteHash($site);
            $chunks = $this->solrRequest('core_en/select?defType=lucene&rows=0&q=' . rawurlencode(sprintf('isChatbotChunk_boolS:true AND siteHash:"%s"', $siteHash)));
            $all = $this->solrRequest('core_en/select?defType=lucene&rows=20&fl=id,siteHash,url&q=*:*');

            $this->assertSame($expectedChunks, $chunks['response']['numFound'] ?? null, sprintf('Site %s, hash %s: %s', $identifier, $siteHash, json_encode($all)));
        }
    }

    #[Test]
    public function exactTermFindsTheChunkContainingIt(): void
    {
        $result = $this->retrieve('Which part has the number KX-4471?', [0, -1]);

        $this->assertSame('c13', $result[0]->chunk->anchor ?? null, $this->dump($result));
    }

    #[Test]
    public function tunedQueryWithBoostsFindsTheChunkAndItsDate(): void
    {
        $configuration = new RetrievalConfiguration(
            resultCount: 5,
            minimumScore: 0.0,
            rankConstant: 60,
            vectorTopK: 20,
            queryFields: 'title^2 content',
            minimumMatch: '2<-1 5<75%',
            typeBoosts: ['pages' => 1.2],
            recencyWeight: 0.5,
            recencyHalfLife: 365,
        );

        $result = $this->retrieve('What is the article number of the replacement filter?', [0, -1], $configuration);

        $this->assertSame('c13', $result[0]->chunk->anchor ?? null, $this->dump($result));
        $this->assertSame('2026-03-01', $result[0]->chunk->date?->format('Y-m-d'), $this->dump($result));
        $this->assertArrayHasKey(RetrievalService::LEXICAL, $result[0]->ranks, $this->dump($result));
    }

    #[Test]
    public function paraphraseFindsTheChunkWithoutSharingItsWords(): void
    {
        $result = $this->retrieve('When may I cancel my agreement?', [0, -1]);

        $this->assertSame('c11', $result[0]->chunk->anchor ?? null, $this->dump($result));
    }

    #[Test]
    public function anonymousVisitorGetsNoChunkOfARestrictedPage(): void
    {
        $result = $this->retrieve('How much do members of the club pay?', [0, -1]);

        $this->assertNotContains('c41', $this->anchors($result), $this->dump($result));
    }

    #[Test]
    public function memberGetsTheChunkOfARestrictedPage(): void
    {
        $result = $this->retrieve('How much do members of the club pay?', [0, -2, 1]);

        $this->assertContains('c41', $this->anchors($result), $this->dump($result));
    }

    #[Test]
    public function chunksOfAnotherSiteInTheSameCoreAreNotFound(): void
    {
        $result = $this->retrieve('What is the notice period of a contract?', [0, -1]);

        $this->assertNotSame([], $result);
        foreach ($result as $scored) {
            $this->assertStringStartsNotWith('http://localhost/b/', $scored->chunk->url, $this->dump($result));
        }
    }

    #[Test]
    public function onlyChunksAreFound(): void
    {
        $result = $this->retrieve('notice period contract', [0, -1]);

        $this->assertNotSame([], $result);
        foreach ($result as $scored) {
            $this->assertStringContainsString('/chunk/', $scored->chunk->id, $this->dump($result));
        }
    }

    #[Test]
    public function questionIsAnsweredByTheChatModelCitingTheChunkOfThePage(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('a');
        $core = $this->get(SolrCoreResolver::class)->forSiteLanguage($site, 0);
        $this->assertNotNull($core);
        $request = new ChatRequest(
            'What is the notice period of the contract?',
            [],
            new RetrievalScope($core, $this->get(SiteHashService::class)->getSiteHash($site), [0, -1])
        );
        $settings = new ChatSettings(
            new ChatbotConfiguration((string)getenv('OLLAMA_URL'), (string)getenv('OLLAMA_EMBEDDING_MODEL')),
            new ChatConfiguration((string)getenv('OLLAMA_CHAT_MODEL'), '', 'No answer.', 500, 6, 300, 10, 60, '', 4, 120),
            new RetrievalConfiguration(resultCount: 3, minimumScore: 0.0, rankConstant: 60, vectorTopK: 20),
        );

        $events = [];
        foreach ($this->get(ChatService::class)->answer($request, $settings) as $line) {
            $events[] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        }

        $types = array_column($events, 'type');
        $this->assertNotContains('error', $types, (string)json_encode($events));
        $this->assertSame('done', end($types));
        $answer = implode('', array_column(array_filter($events, static fn(array $event): bool => $event['type'] === 'token'), 'text'));
        $this->assertNotSame('', trim($answer), (string)json_encode($events));
        $this->assertNotSame('No answer.', $answer, (string)json_encode($events));
        $sources = array_values(array_filter($events, static fn(array $event): bool => $event['type'] === 'sources'))[0]['sources'] ?? [];
        $urls = array_column($sources, 'url');
        $this->assertContains('#c11', array_map(static fn(string $url): string => substr($url, -4), $urls), (string)json_encode($sources));
    }

    /**
     * @param list<int> $userGroups
     * @return list<ScoredChunk>
     */
    private function retrieve(string $question, array $userGroups, ?RetrievalConfiguration $configuration = null): array
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('a');
        $core = $this->get(SolrCoreResolver::class)->forSiteLanguage($site, 0);
        $this->assertNotNull($core);
        $scope = new RetrievalScope($core, $this->get(SiteHashService::class)->getSiteHash($site), $userGroups);
        return $this->get(RetrievalService::class)->retrieve(
            $question,
            $scope,
            $configuration ?? new RetrievalConfiguration(resultCount: 5, minimumScore: 0.0, rankConstant: 60, vectorTopK: 20)
        );
    }

    /**
     * @param list<ScoredChunk> $result
     * @return list<string>
     */
    private function anchors(array $result): array
    {
        return array_map(static fn(ScoredChunk $scored): string => $scored->chunk->anchor, $result);
    }

    /**
     * @param list<ScoredChunk> $result
     */
    private function dump(array $result): string
    {
        return (string)json_encode(
            array_map(static fn(ScoredChunk $scored): array => [$scored->score, $scored->chunk->url, $scored->chunk->content], $result),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        );
    }

    /**
     * @param non-empty-string $identifier
     * @param non-empty-string $base
     */
    private function writeSite(string $identifier, int $rootPageId, string $base): void
    {
        $this->writeSiteConfiguration(
            $identifier,
            $this->buildSiteConfiguration($rootPageId, $base, 'Home', [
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
            ]
        );
        file_put_contents($this->instancePath . '/typo3conf/sites/' . $identifier . '/setup.typoscript', self::SITE_TYPOSCRIPT);
    }

    /**
     * @param list<int> $uids
     */
    private function indexPages(array $uids): void
    {
        $queue = $this->get(Queue::class);
        foreach ($uids as $uid) {
            $queue->updateItem('pages', $uid);
            $items = $queue->getItems('pages', $uid);
            $this->assertNotEmpty($items, sprintf('The index queue holds no item for page %d.', $uid));
            $this->assertTrue($this->get(IndexingService::class)->indexItems($items), sprintf('EXT:solr failed to index page %d.', $uid));
        }
        $this->assertNotNull($this->get(SiteRepository::class)->getSiteByRootPageId(1));
        $this->solrRequest('core_en/update?commit=true', 'POST', ['json' => []]);
    }

    private function uploadEmbeddingModel(): void
    {
        $requestFactory = $this->get(RequestFactory::class);
        $requestFactory->request($this->solrUrl('core_en/schema/text-to-vector-model-store/language-models'), 'DELETE', [
            'http_errors' => false,
        ]);
        $requestFactory->request($this->solrUrl('core_en/schema/text-to-vector-model-store'), 'PUT', [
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
        $requestFactory->request($this->solrUrl('admin/cores?action=RELOAD&core=core_en'));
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
