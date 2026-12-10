<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Integration\Feasibility;

use ApacheSolrForTypo3\Solr\Domain\Site\SiteRepository;
use ApacheSolrForTypo3\Solr\IndexQueue\IndexingService;
use ApacheSolrForTypo3\Solr\IndexQueue\Queue;
use ApacheSolrForTypo3\Solr\System\Cache\TwoLevelCache;
use ApacheSolrForTypo3\Solr\System\Configuration\ConfigurationManager;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;
use SBUERK\TYPO3\Testing\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Feasibility of change add-embedding-model-setup, task 1.2: a TypoScript condition switches on the textToVector
 * chain for indexing, while the site search of a visitor keeps query.type 0.
 *
 * The condition matches requests without a remote address. EXT:solr's SolrWriteService decides about the chain
 * from the site configuration, which ConfigurationManager builds from a synthetic request without normalized
 * params; the search plugin reads the visitor's request, which has a remote address.
 */
final class VectorChainOnlyWhileIndexingTest extends AbstractFunctionalTestCase
{
    use SiteBasedTestTrait;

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
        __DIR__ . '/../Fixtures/Extensions/solr_chatbot_indexing_context',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        if ((string)getenv('SOLR_HOST') === '' || (string)getenv('OLLAMA_URL') === '') {
            $this->markTestSkipped('SOLR_HOST and OLLAMA_URL are not set; run the suite through Build/Scripts/runTests.sh.');
        }
        $this->importCSVDataSet(__DIR__ . '/Fixtures/IndexingSite.csv');
        $this->writeSiteConfiguration(
            'indexing',
            $this->buildSiteConfiguration(1, 'http://localhost/', 'Home', [
                'solr_enabled_read' => true,
                'solr_scheme_read' => 'http',
                'solr_host_read' => (string)getenv('SOLR_HOST'),
                'solr_port_read' => (int)getenv('SOLR_PORT'),
                'solr_core_read' => 'core_en',
            ]),
            [$this->buildDefaultLanguageConfiguration('EN', '/')]
        );
        $this->uploadEmbeddingModel();
    }

    protected function tearDown(): void
    {
        GeneralUtility::makeInstance(TwoLevelCache::class, 'runtime')->flush();
        parent::tearDown();
    }

    #[Test]
    public function indexingSendsTheVectorChain(): void
    {
        $site = $this->get(SiteRepository::class)->getSiteByRootPageId(1);
        $this->assertNotNull($site);
        $queue = $this->get(Queue::class);
        $this->assertGreaterThan(0, $queue->updateItem('pages', 2), 'The index queue refused page 2.');
        $items = $queue->getItemsToIndex($site);
        $this->assertNotEmpty($items, 'The index queue holds no item for page 2.');

        $indexed = $this->get(IndexingService::class)->indexItems($items);

        $this->assertTrue($indexed, 'EXT:solr reported a failed indexing run.');
        $this->assertSame('', $this->queueErrors());
        $this->solrRequest('core_en/update?commit=true', 'POST', ['json' => []]);
        $pages = $this->solrRequest('core_en/select?defType=lucene&fl=uid&fq=type:pages&q=*:*');
        $this->assertContains(2, array_column($pages['response']['docs'], 'uid'), 'Page 2 was not indexed at all.');
        // The select handler defaults to edismax, which ignores local params in q.
        $query = '{!knn_text_to_vector model=language-models f=vector topK=5}How long is the notice period?';
        $result = $this->solrRequest('core_en/select?defType=lucene&fl=uid&fq=type:pages&q=' . rawurlencode($query));
        $this->assertContains(2, array_column($result['response']['docs'], 'uid'), 'Page 2 has no vector.');
    }

    #[Test]
    public function siteConfigurationOfExtSolrEnablesVectors(): void
    {
        $site = $this->get(SiteRepository::class)->getSiteByRootPageId(1);
        $this->assertNotNull($site);

        $this->assertSame(1, $site->getSolrConfiguration()->getSearchQueryType());
    }

    #[Test]
    public function siteSearchOfAVisitorKeepsQueryTypeZero(): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByRootPageId(1);
        $serverParams = [
            'HTTP_HOST' => 'localhost',
            'REMOTE_ADDR' => '192.0.2.10',
            'REQUEST_URI' => '/contracts',
            'SCRIPT_NAME' => '/index.php',
        ];
        $request = (new ServerRequest('http://localhost/contracts', 'GET', 'php://input', [], $serverParams))
            ->withQueryParams(['id' => 2])
            ->withAttribute('site', $site)
            ->withAttribute('language', $site->getDefaultLanguage())
            ->withAttribute('normalizedParams', NormalizedParams::createFromServerParams($serverParams));

        $configuration = $this->get(ConfigurationManager::class)->getTypoScriptFromRequest($request);

        $this->assertSame(0, $configuration->getSearchQueryType());
    }

    private function queueErrors(): string
    {
        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable('tx_solr_indexqueue_item');
        $result = $queryBuilder
            ->select('errors')
            ->from('tx_solr_indexqueue_item')
            ->where($queryBuilder->expr()->neq('errors', $queryBuilder->createNamedParameter('', Connection::PARAM_STR)))
            ->executeQuery();
        $errors = '';
        while ($row = $result->fetchAssociative()) {
            $errors .= $row['errors'] . PHP_EOL;
        }
        return $errors;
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
        $requestFactory->request(sprintf('http://%s:%s/solr/admin/cores?action=RELOAD&core=core_en', getenv('SOLR_HOST'), getenv('SOLR_PORT')));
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
