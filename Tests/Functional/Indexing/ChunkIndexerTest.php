<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Indexing;

use ApacheSolrForTypo3\Solr\System\Solr\Document\Document;
use Calien\SolrChatbot\Domain\ChunkingConfiguration;
use Calien\SolrChatbot\Domain\ChunkSourceContext;
use Calien\SolrChatbot\Domain\ContentElementDetection;
use Calien\SolrChatbot\Domain\ContentElementText;
use Calien\SolrChatbot\Domain\SolrCore;
use Calien\SolrChatbot\Domain\TextBlock;
use Calien\SolrChatbot\Indexing\ChunkIndexer;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use Calien\SolrChatbot\Tests\Functional\WireMockTrait;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Site\Entity\Site;

final class ChunkIndexerTest extends AbstractFunctionalTestCase
{
    use WireMockTrait;

    protected array $testExtensionsToLoad = [
        'apache-solr-for-typo3/solr',
        'calien/solr-chatbot',
        __DIR__ . '/../Fixtures/Extensions/solr_chatbot_chunk_event_probe',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        if ((string)getenv('MOCK_BASE_URL') === '') {
            $this->markTestSkipped('MOCK_BASE_URL is not set; run the suite through Build/Scripts/runTests.sh.');
        }
        $this->resetWireMock();
        $this->stub([
            'method' => 'POST',
            'urlPath' => '/solr/core_en/update',
        ], [
            'status' => 200,
        ]);
    }

    #[Test]
    public function pageWithoutContentElementsLosesItsChunks(): void
    {
        $core = new SolrCore('core_en', getenv('MOCK_BASE_URL') . '/solr/core_en/', getenv('MOCK_BASE_URL') . '/solr/', '', '');

        $written = $this->get(ChunkIndexer::class)->index(self::context(), [], $core);

        $this->assertSame(0, $written);
        $updates = $this->findRequests('POST', '/solr/core_en/update', 'urlPath');
        $this->assertCount(1, $updates);
        $this->assertStringContainsString('chunkPageDocument_stringS', $updates[0]['body']);
        $this->assertStringNotContainsString('update.chain', $updates[0]['url']);
    }

    #[Test]
    public function listenersChangeTextsAndChunkDocumentsBeforeTheyAreWritten(): void
    {
        $core = new SolrCore('core_en', getenv('MOCK_BASE_URL') . '/solr/core_en/', getenv('MOCK_BASE_URL') . '/solr/', '', '');
        $texts = [
            new ContentElementText('c11', ['Notice period'], [
                new TextBlock('Notice period', true),
                new TextBlock('The notice period of the contract is three months to the end of a quarter.', false),
            ]),
            new ContentElementText('c12', ['Documents'], [
                new TextBlock('Documents', true),
                new TextBlock('Signed contract and the terms and conditions of the contract.', false),
            ]),
        ];

        $written = $this->get(ChunkIndexer::class)->index(self::context(), $texts, $core);

        $this->assertSame(1, $written);
        $chunkUpdates = array_values(array_filter(
            $this->findRequests('POST', '/solr/core_en/update', 'urlPath'),
            static fn(array $update): bool => str_contains($update['url'], 'update.chain=textToVector')
        ));
        $this->assertCount(1, $chunkUpdates);
        $this->assertStringContainsString('three months', $chunkUpdates[0]['body']);
        $this->assertStringNotContainsString('Signed contract', $chunkUpdates[0]['body']);
        $this->assertStringContainsString('"chatbotProbe_stringS":"added by pages"', $chunkUpdates[0]['body']);
    }

    #[Test]
    public function chunksCarryTheContentDateOfTheirPage(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ChunkDates.csv');
        $core = new SolrCore('core_en', getenv('MOCK_BASE_URL') . '/solr/core_en/', getenv('MOCK_BASE_URL') . '/solr/', '', '');
        $texts = [
            new ContentElementText('c11', ['Notice period'], [
                new TextBlock('Notice period', true),
                new TextBlock('The notice period of the contract is three months to the end of a quarter.', false),
            ]),
        ];

        $this->get(ChunkIndexer::class)->index(self::context(), $texts, $core);

        $chunkUpdates = array_values(array_filter(
            $this->findRequests('POST', '/solr/core_en/update', 'urlPath'),
            static fn(array $update): bool => str_contains($update['url'], 'update.chain=textToVector')
        ));
        $this->assertCount(1, $chunkUpdates);
        $this->assertStringContainsString('"chunkDate_dateS":"2026-03-01T09:15:00Z"', $chunkUpdates[0]['body']);
    }

    private static function context(): ChunkSourceContext
    {
        $site = new Site('indexing', 1, [
            'base' => 'http://localhost/',
            'languages' => [
                [
                    'languageId' => 0,
                    'title' => 'English',
                    'locale' => 'en_US.UTF-8',
                    'base' => '/',
                ],
            ],
        ]);
        $page = new Document();
        $page->setField('id', 'a1b2/pages/2/0/0/0');
        $page->setField('uid', 2);
        $page->setField('title', 'Contracts');
        $page->setField('url', 'http://localhost/contracts');
        return new ChunkSourceContext(
            site: $site,
            language: $site->getDefaultLanguage(),
            table: 'pages',
            uid: 2,
            document: $page,
            chunking: new ChunkingConfiguration(true, ContentElementDetection::Auto, 'id', '/^c[0-9]+$/', false, 20, 1500, 150),
            userGroups: [0, -1],
        );
    }
}
