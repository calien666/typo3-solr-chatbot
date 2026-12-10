<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Solr;

use ApacheSolrForTypo3\Solr\System\Solr\Document\Document;
use Calien\SolrChatbot\Exception\DocumentsNotWrittenException;
use Calien\SolrChatbot\Solr\SolrCoreResolver;
use Calien\SolrChatbot\Solr\VectorDocumentWriter;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use Calien\SolrChatbot\Tests\Functional\ChatbotSiteTrait;
use Calien\SolrChatbot\Tests\Functional\WireMockTrait;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Site\SiteFinder;

final class VectorDocumentWriterTest extends AbstractFunctionalTestCase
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
        $mock = parse_url((string)getenv('MOCK_BASE_URL'));
        $this->writeChatbotSite('http://ollama:11434', [
            'solr_use_write_connection' => true,
            'solr_scheme_write' => 'http',
            'solr_host_write' => $mock['host'] ?? '',
            'solr_port_write' => $mock['port'] ?? 80,
            'solr_path_write' => '/indexing',
            'solr_username_write' => 'indexer',
            'solr_password_write' => 'secret',
        ]);
    }

    protected function tearDown(): void
    {
        $this->resetSolrCaches();
        parent::tearDown();
    }

    #[Test]
    public function documentsAreWrittenThroughTheVectorChainOfTheWriteConnection(): void
    {
        $this->stub([
            'method' => 'POST',
            'urlPath' => '/indexing/solr/core_de/update',
            'queryParameters' => [
                'update.chain' => [
                    'equalTo' => 'textToVector',
                ],
            ],
            'basicAuthCredentials' => [
                'username' => 'indexer',
                'password' => 'secret',
            ],
        ], [
            'status' => 200,
            'jsonBody' => [
                'responseHeader' => [
                    'status' => 0,
                ],
            ],
        ]);
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('chatbot');
        $core = $this->get(SolrCoreResolver::class)->forSiteLanguage($site, 1);
        $this->assertNotNull($core);
        $document = new Document();
        $document->setField('id', 'page/2/chunk/1');
        $document->setField('vectorContent', 'Verträge › Kündigungsfrist: Drei Monate zum Quartalsende.');

        $this->get(VectorDocumentWriter::class)->write($core, [$document]);

        $requests = $this->findRequests('POST', '/indexing/solr/core_de/update?update.chain=textToVector');
        $this->assertCount(1, $requests);
        $this->assertSame(
            [
                [
                    'id' => 'page/2/chunk/1',
                    'vectorContent' => 'Verträge › Kündigungsfrist: Drei Monate zum Quartalsende.',
                ],
            ],
            json_decode($requests[0]['body'], true)
        );
    }

    #[Test]
    public function refusedUpdateIsAnError(): void
    {
        $this->stub([
            'method' => 'POST',
            'urlPath' => '/indexing/solr/core_en/update',
        ], [
            'status' => 500,
        ]);
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('chatbot');
        $core = $this->get(SolrCoreResolver::class)->forSiteLanguage($site, 0);
        $this->assertNotNull($core);
        $document = new Document();
        $document->setField('id', 'page/2/chunk/1');

        $this->expectException(DocumentsNotWrittenException::class);
        $this->expectExceptionCode(1796940865);

        $this->get(VectorDocumentWriter::class)->write($core, [$document]);
    }
}
