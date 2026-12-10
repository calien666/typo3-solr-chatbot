<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Backend;

use Calien\SolrChatbot\Backend\IndexOverviewController;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use Calien\SolrChatbot\Tests\Functional\ChatbotSiteTrait;
use Calien\SolrChatbot\Tests\Functional\WireMockTrait;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

final class IndexOverviewControllerTest extends AbstractFunctionalTestCase
{
    use ChatbotSiteTrait;
    use WireMockTrait;

    protected function setUp(): void
    {
        parent::setUp();
        if ((string)getenv('MOCK_BASE_URL') === '') {
            $this->markTestSkipped('MOCK_BASE_URL is not set; run the suite through Build/Scripts/runTests.sh.');
        }
        $this->resetWireMock();
        $this->writeChatbotSite('http://ollama:11434');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/OverviewPages.csv');
    }

    protected function tearDown(): void
    {
        $this->resetSolrCaches();
        unset($GLOBALS['BE_USER'], $GLOBALS['LANG'], $GLOBALS['TYPO3_REQUEST']);
        parent::tearDown();
    }

    #[Test]
    public function pageViewListsEveryPageDocumentWithItsChunks(): void
    {
        $this->logIn(1);
        $this->stubSelect('core_en', 'uid:2', 2, [
            [
                'id' => 'site/pages/2/0/0/0',
                'access' => [
                    'r:0',
                    'c:0',
                ],
                'url' => 'http://localhost/contracts',
            ],
            [
                'id' => 'site/pages/2/0/0/1',
                'access' => [
                    'r:0',
                    'c:0,1',
                ],
                'url' => 'http://localhost/contracts',
            ],
        ]);
        $this->stubSelect('core_en', 'chunkPageDocument_stringS:"site/pages/2/0/0/0"', 1, [
            [
                'id' => 'site/pages/2/0/0/0/chunk/1',
                'chunkAnchor_stringS' => 'c11',
                'title' => 'Contracts › Notice period',
                'url' => 'http://localhost/contracts#c11',
                'content' => 'Three months to the end of a quarter.',
            ],
        ]);
        $this->stubSelect('core_en', 'chunkPageDocument_stringS:"site/pages/2/0/0/1"', 1, [
            [
                'id' => 'site/pages/2/0/0/1/chunk/1',
                'chunkAnchor_stringS' => 'c12',
                'title' => 'Contracts › Member discount',
                'url' => 'http://localhost/contracts#c12',
                'content' => 'Members pay forty euros.',
            ],
        ]);

        $html = (string)$this->get(IndexOverviewController::class)->handleRequest($this->moduleRequest([
            'id' => '2',
        ]))->getBody();

        $this->assertStringContainsString('site/pages/2/0/0/0', $html);
        $this->assertStringContainsString('site/pages/2/0/0/1', $html);
        $this->assertStringContainsString('r:0, c:0,1', $html);
        $this->assertStringContainsString('c11', $html);
        $this->assertStringContainsString('Contracts › Member discount', $html);
        $this->assertStringContainsString('>37<', $html);
    }

    #[Test]
    public function pageDocumentWithoutChunksNamesTheDetectionSettings(): void
    {
        $this->logIn(1);
        $this->stubSelect('core_en', 'uid:2', 1, [
            [
                'id' => 'site/pages/2/0/0/0',
                'access' => [
                    'r:0',
                    'c:0',
                ],
                'url' => 'http://localhost/contracts',
            ],
        ]);
        $this->stubSelect('core_en', 'chunkPageDocument_stringS:"site/pages/2/0/0/0"', 0, []);

        $html = (string)$this->get(IndexOverviewController::class)->handleRequest($this->moduleRequest([
            'id' => '2',
        ]))->getBody();

        $this->assertStringContainsString('has no chunks', $html);
        $this->assertStringContainsString('solrChatbot.chunking.elementPattern', $html);
    }

    #[Test]
    public function pageNotIndexedInTheSelectedLanguageIsReported(): void
    {
        $this->logIn(1);
        $this->stubSelect('core_de', 'uid:2', 0, []);

        $html = (string)$this->get(IndexOverviewController::class)->handleRequest($this->moduleRequest([
            'id' => '2',
            'language' => '1',
        ]))->getBody();

        $this->assertStringContainsString('not indexed in the language Deutsch', $html);
        $this->assertCount(1, $this->findRequests('GET', '/solr/core_de/select', 'urlPath'));
        $this->assertSame([], $this->findRequests('GET', '/solr/core_en/select', 'urlPath'));
    }

    #[Test]
    public function pageWithoutReadAccessShowsNothing(): void
    {
        $this->logIn(2);

        $html = (string)$this->get(IndexOverviewController::class)->handleRequest($this->moduleRequest([
            'id' => '2',
        ]))->getBody();

        $this->assertStringContainsString('Select a page in the page tree.', $html);
        $this->assertSame([], $this->findRequests('GET', '/solr/core_en/select', 'urlPath'));
    }

    #[Test]
    public function siteRootShowsTheCountsPerCoreAndThePagesWithoutChunks(): void
    {
        $this->logIn(1);
        $this->stubSelect('core_en', 'uid:1', 0, []);
        $this->stubCount('core_en', 'type:pages', 40);
        $this->stubCount('core_en', 'isChatbotChunk_boolS:true', 120);
        $this->stubCount('core_de', 'type:pages', 12);
        $this->stubCount('core_de', 'isChatbotChunk_boolS:true', 30);
        $this->stubSelect('core_en', '-_query_:"{!join from=chunkPageDocument_stringS to=id}isChatbotChunk_boolS:true"', 3, [
            [
                'uid' => 7,
                'title' => 'Imprint',
                'url' => 'http://localhost/imprint',
            ],
        ]);
        $this->stubSelect('core_de', '-_query_:"{!join from=chunkPageDocument_stringS to=id}isChatbotChunk_boolS:true"', 5, []);

        $html = (string)$this->get(IndexOverviewController::class)->handleRequest($this->moduleRequest([
            'id' => '1',
        ]))->getBody();

        $this->assertStringContainsString('core_en', $html);
        $this->assertStringContainsString('core_de', $html);
        $this->assertStringContainsString('>40<', $html);
        $this->assertStringContainsString('>120<', $html);
        $this->assertStringContainsString('>3<', $html);
        $this->assertStringContainsString('>5<', $html);
        $this->assertStringContainsString('http://localhost/imprint', $html);
        foreach (['core_en', 'core_de'] as $core) {
            foreach ($this->findRequests('GET', '/solr/' . $core . '/select', 'urlPath') as $request) {
                parse_str((string)parse_url($request['url'], PHP_URL_QUERY), $parameters);
                $this->assertArrayHasKey('rows', $parameters, $request['url']);
                $this->assertLessThanOrEqual(50, (int)$parameters['rows'], $request['url']);
            }
        }
    }

    private function logIn(int $userUid): void
    {
        $backendUser = $this->setUpBackendUser($userUid);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    /**
     * @param array<string, string> $query
     */
    private function moduleRequest(array $query): ServerRequestInterface
    {
        $module = $this->get(ModuleProvider::class)->getModule('searchbackend_chatbot');
        $request = (new ServerRequest('http://localhost/typo3/module/searchbackend/chatbot?' . http_build_query($query), 'GET'))
            ->withQueryParams($query)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('module', $module)
            ->withAttribute('route', $this->get(Router::class)->getRoute('searchbackend_chatbot'));
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $GLOBALS['TYPO3_REQUEST'] = $request;
        return $request;
    }

    /**
     * @param list<array<string, mixed>> $docs
     */
    private function stubSelect(string $core, string $filter, int $numFound, array $docs): void
    {
        $this->stub([
            'method' => 'GET',
            'urlPath' => '/solr/' . $core . '/select',
            'queryParameters' => [
                'fq' => [
                    'equalTo' => $filter,
                ],
            ],
        ], [
            'status' => 200,
            'jsonBody' => [
                'response' => [
                    'numFound' => $numFound,
                    'start' => 0,
                    'docs' => $docs,
                ],
            ],
        ]);
    }

    private function stubCount(string $core, string $filter, int $numFound): void
    {
        $this->stub([
            'method' => 'GET',
            'urlPath' => '/solr/' . $core . '/select',
            'queryParameters' => [
                'fq' => [
                    'equalTo' => $filter,
                ],
                'rows' => [
                    'equalTo' => '0',
                ],
            ],
        ], [
            'status' => 200,
            'jsonBody' => [
                'response' => [
                    'numFound' => $numFound,
                    'start' => 0,
                    'docs' => [],
                ],
            ],
        ]);
    }
}
