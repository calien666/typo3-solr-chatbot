<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Indexing;

use ApacheSolrForTypo3\Solr\System\Solr\Document\Document;
use Calien\SolrChatbot\Domain\Chunk;
use Calien\SolrChatbot\Indexing\ChunkDocumentFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ChunkDocumentFactoryTest extends TestCase
{
    #[Test]
    public function chunkInheritsTheVisibilityOfItsPage(): void
    {
        $documents = (new ChunkDocumentFactory())->create($this->pageDocument(), [
            new Chunk('c42', ['Notice period'], 'Three months to the end of a quarter.'),
        ]);

        $this->assertCount(1, $documents);
        $fields = $documents[0]->getFields();
        foreach (['site', 'typo3Context', 'siteHash', 'domain', 'appKey', 'type', 'uid', 'pid', 'variantId', 'typeNum', 'created', 'changed', 'rootline', 'access', 'endtime'] as $name) {
            $this->assertSame($this->pageDocument()->getFields()[$name], $fields[$name] ?? null, $name);
        }
        $this->assertArrayNotHasKey('keywords', $fields);
        $this->assertArrayNotHasKey('description', $fields);
    }

    #[Test]
    public function chunkCarriesItsContentAndAnchor(): void
    {
        $documents = (new ChunkDocumentFactory())->create($this->pageDocument(), [
            new Chunk('c42', ['Notice period'], 'Three months to the end of a quarter.'),
            new Chunk('c43', [], 'Contracts run for one year.'),
        ]);

        $this->assertSame('a1b2/pages/2/0/0/0/chunk/1', $documents[0]['id']);
        $this->assertTrue($documents[0]['isChatbotChunk_boolS']);
        $this->assertSame('c42', $documents[0]['chunkAnchor_stringS']);
        $this->assertSame('a1b2/pages/2/0/0/0', $documents[0]['chunkPageDocument_stringS']);
        $this->assertSame('Contracts', $documents[0]['pageTitle_stringS']);
        $this->assertSame('Notice period', $documents[0]['title']);
        $this->assertSame('Three months to the end of a quarter.', $documents[0]['content']);
        $this->assertSame('http://localhost/contracts#c42', $documents[0]['url']);
        $this->assertSame('Contracts › Notice period: Three months to the end of a quarter.', $documents[0]['vectorContent']);

        $this->assertSame('a1b2/pages/2/0/0/0/chunk/2', $documents[1]['id']);
        $this->assertSame('Contracts', $documents[1]['title']);
        $this->assertSame('Contracts: Contracts run for one year.', $documents[1]['vectorContent']);
    }

    #[Test]
    public function chunkCopiesTheMetadataFieldsOfItsRecord(): void
    {
        $record = $this->pageDocument();
        $record->setField('datetime_dateS', '2026-12-01T09:00:00Z');
        $record->setField('category_stringM', ['Contracts', 'Notice']);

        $documents = (new ChunkDocumentFactory())->create($record, [
            new Chunk('', ['New notice periods'], 'Contracts can be ended with one month notice.'),
        ], ['datetime_dateS', 'category_stringM', 'missing_stringS']);

        $this->assertSame('2026-12-01T09:00:00Z', $documents[0]['datetime_dateS']);
        $this->assertSame(['Contracts', 'Notice'], $documents[0]['category_stringM']);
        $this->assertArrayNotHasKey('missing_stringS', $documents[0]->getFields());
        $this->assertSame('http://localhost/contracts', $documents[0]['url']);
    }

    #[Test]
    public function chunkCarriesTheContentDateInUtc(): void
    {
        $documents = (new ChunkDocumentFactory())->create($this->pageDocument(), [
            new Chunk('c42', [], 'Text'),
            new Chunk('c43', [], 'More text'),
        ], [], new \DateTimeImmutable('2026-03-01 10:15:00', new \DateTimeZone('Europe/Berlin')));

        $this->assertSame('2026-03-01T09:15:00Z', $documents[0]['chunkDate_dateS']);
        $this->assertSame('2026-03-01T09:15:00Z', $documents[1]['chunkDate_dateS']);
    }

    #[Test]
    public function chunkWithoutContentDateHasNoDateField(): void
    {
        $documents = (new ChunkDocumentFactory())->create($this->pageDocument(), [
            new Chunk('c42', [], 'Text'),
        ]);

        $this->assertArrayNotHasKey('chunkDate_dateS', $documents[0]->getFields());
    }

    #[Test]
    public function fragmentOfThePageUrlIsReplaced(): void
    {
        $page = $this->pageDocument();
        $page->setField('url', 'http://localhost/contracts?type=1#top');

        $documents = (new ChunkDocumentFactory())->create($page, [
            new Chunk('c42', [], 'Text'),
        ]);

        $this->assertSame('http://localhost/contracts?type=1#c42', $documents[0]['url']);
    }

    #[Test]
    public function chunkWithoutAnchorLinksToThePageWithoutFragment(): void
    {
        $page = $this->pageDocument();
        $page->setField('url', 'http://localhost/contracts?type=1#top');

        $documents = (new ChunkDocumentFactory())->create($page, [
            new Chunk('', [], 'Text'),
        ]);

        $this->assertSame('', $documents[0]['chunkAnchor_stringS']);
        $this->assertSame('http://localhost/contracts?type=1', $documents[0]['url']);
    }

    private function pageDocument(): Document
    {
        $document = new Document();
        $document->setField('id', 'a1b2/pages/2/0/0/0');
        $document->setField('site', 'localhost');
        $document->setField('typo3Context', 'Testing');
        $document->setField('siteHash', 'a1b2');
        $document->setField('domain', 'localhost');
        $document->setField('appKey', 'EXT:solr');
        $document->setField('type', 'pages');
        $document->setField('uid', 2);
        $document->setField('pid', 1);
        $document->setField('variantId', 'a1b2/pages/2');
        $document->setField('typeNum', 0);
        $document->setField('created', 1765000000);
        $document->setField('changed', 1765000100);
        $document->setField('rootline', '0-1/1-2/');
        $document->setField('access', 'r:0');
        $document->setField('endtime', 1893456000);
        $document->setField('title', 'Contracts');
        $document->setField('description', 'All about contracts');
        $document->setField('keywords', ['contract']);
        $document->setField('content', 'Whole page text');
        $document->setField('url', 'http://localhost/contracts');
        return $document;
    }
}
