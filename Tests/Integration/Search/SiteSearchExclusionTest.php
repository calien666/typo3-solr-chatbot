<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Integration\Search;

use ApacheSolrForTypo3\Solr\ConnectionManager;
use ApacheSolrForTypo3\Solr\Domain\Search\Query\Query;
use ApacheSolrForTypo3\Solr\Domain\Search\Query\QueryBuilder;
use ApacheSolrForTypo3\Solr\Domain\Site\Site;
use ApacheSolrForTypo3\Solr\Domain\Site\SiteRepository;
use ApacheSolrForTypo3\Solr\IndexQueue\IndexingService;
use ApacheSolrForTypo3\Solr\IndexQueue\Queue;
use ApacheSolrForTypo3\Solr\Search;
use ApacheSolrForTypo3\Solr\System\Cache\TwoLevelCache;
use ApacheSolrForTypo3\Solr\System\Util\SiteUtility;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;
use SBUERK\TYPO3\Testing\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Configuration\SiteConfiguration;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The site set's query filter keeps chunks out of EXT:solr's search and suggest queries. The site TypoScript lives
 * next to the site configuration, because a sys_template record with "clear" would drop the TypoScript of sets.
 */
final class SiteSearchExclusionTest extends AbstractFunctionalTestCase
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
        page.10 = TEXT
        page.10.value = <!--TYPO3SEARCH_begin--><div id="c11"><h2>Notice period</h2><p>The notice period of the contract is three months to the end of a quarter.</p></div><div id="c12"><h2>Documents</h2><p>Bring the signed contract and the terms and conditions.</p></div><!--TYPO3SEARCH_end-->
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
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SearchSite.csv');
        $this->writeSiteConfiguration(
            'search',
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
                'solr_core_read' => 'core_en',
            ]),
            [$this->buildDefaultLanguageConfiguration('EN', '/')]
        );
        file_put_contents($this->instancePath . '/typo3conf/sites/search/setup.typoscript', self::SITE_TYPOSCRIPT);
        $this->get(SiteConfiguration::class)->siteConfigurationChanged();
        $this->uploadEmbeddingModel();
        $this->solrRequest('core_en/update?commit=true', 'POST', [
            'json' => [
                'delete' => [
                    'query' => 'type:pages',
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
    public function searchTermOfAChunkFindsOnlyThePage(): void
    {
        $site = $this->indexContractsPage();

        $query = GeneralUtility::makeInstance(QueryBuilder::class, $site->getSolrConfiguration())->buildSearchQuery('quarter');
        $result = $this->search($query);

        $this->assertSame([2], array_column($result['response']['docs'], 'uid'));
        $this->assertStringNotContainsString('/chunk/', (string)$result['response']['docs'][0]['id']);
    }

    #[Test]
    public function suggestionsAreNotDerivedFromChunks(): void
    {
        $this->indexContractsPage();

        $query = GeneralUtility::makeInstance(QueryBuilder::class, $this->siteOfThePage()->getSolrConfiguration())
            ->buildSuggestQuery('quart', [], 2, [0, -1]);
        $result = $this->search($query);

        $this->assertSame(['quarter', 1], $result['facet_counts']['facet_fields']['spell'] ?? null);
    }

    /**
     * Indexes page 2 and proves that a chunk holding the search term exists, so only the filter keeps it out.
     */
    private function indexContractsPage(): Site
    {
        $site = $this->siteOfThePage();
        $queue = $this->get(Queue::class);
        $this->assertGreaterThan(0, $queue->updateItem('pages', 2), 'The index queue refused page 2.');
        $this->assertTrue($this->get(IndexingService::class)->indexItems($queue->getItemsToIndex($site)), 'EXT:solr reported a failed indexing run.');
        $this->solrRequest('core_en/update?commit=true', 'POST', ['json' => []]);
        $chunks = $this->solrRequest('core_en/select?defType=lucene&fl=id&q=' . rawurlencode('isChatbotChunk_boolS:true AND uid:2 AND content:quarter'));
        $this->assertSame(1, $chunks['response']['numFound'], 'No chunk of page 2 holds the search term.');
        return $site;
    }

    private function siteOfThePage(): Site
    {
        $site = $this->get(SiteRepository::class)->getSiteByRootPageId(1);
        $this->assertNotNull($site);
        return $site;
    }

    /**
     * @return array<string, mixed>
     */
    private function search(Query $query): array
    {
        $connection = $this->get(ConnectionManager::class)->getConnectionByRootPageId(1, 0);
        $response = GeneralUtility::makeInstance(Search::class, $connection)->search($query, 0, 10);
        $this->assertNotNull($response);
        $decoded = json_decode((string)$response->getRawResponse(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);
        return $decoded;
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
