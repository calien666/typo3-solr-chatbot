<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Indexing;

use ApacheSolrForTypo3\Solr\System\Solr\Document\Document;
use Calien\SolrChatbot\Domain\ChunkingConfiguration;
use Calien\SolrChatbot\Domain\ContentElementDetection;
use Calien\SolrChatbot\Domain\SolrCore;
use Calien\SolrChatbot\Indexing\PageChunkIndexer;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use Calien\SolrChatbot\Tests\Functional\WireMockTrait;
use PHPUnit\Framework\Attributes\Test;

final class PageChunkIndexerTest extends AbstractFunctionalTestCase
{
    use WireMockTrait;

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
        $page = new Document();
        $page->setField('id', 'a1b2/pages/2/0/0/0');
        $page->setField('uid', 2);
        $page->setField('title', 'Contracts');
        $page->setField('url', 'http://localhost/contracts');
        $core = new SolrCore('core_en', getenv('MOCK_BASE_URL') . '/solr/core_en/', getenv('MOCK_BASE_URL') . '/solr/', '', '');

        $written = $this->get(PageChunkIndexer::class)->index(
            $page,
            '<html><body><div id="main"><p>Text without content element ids.</p></div></body></html>',
            new ChunkingConfiguration(true, ContentElementDetection::Auto, 'id', '/^c[0-9]+$/', false, 20, 1500, 150),
            $core
        );

        $this->assertSame(0, $written);
        $updates = $this->findRequests('POST', '/solr/core_en/update', 'urlPath');
        $this->assertCount(1, $updates);
        $this->assertStringContainsString('chunkPageDocument_stringS', $updates[0]['body']);
        $this->assertStringNotContainsString('update.chain', $updates[0]['url']);
    }
}
