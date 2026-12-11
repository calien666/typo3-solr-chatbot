<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Indexing;

use ApacheSolrForTypo3\Solr\System\Solr\Document\Document;
use Calien\SolrChatbot\Domain\Chunk;

/**
 * Builds the Solr documents of the chunks of a page or record document. Every chunk keeps the fields that decide
 * where and for whom the document is found (site, type, uid, access, rootline, …), so EXT:solr's garbage collection
 * and access filters treat it like its document.
 */
final class ChunkDocumentFactory
{
    private const INHERITED_FIELDS = [
        'site',
        'typo3Context',
        'siteHash',
        'domain',
        'appKey',
        'type',
        'uid',
        'pid',
        'variantId',
        'typeNum',
        'created',
        'changed',
        'rootline',
        'access',
        'endtime',
    ];

    /**
     * @param list<Chunk> $chunks
     * @param list<string> $metadata Further fields of the document every chunk copies, where the document has them
     * @param \DateTimeImmutable|null $date The date of the content, written to `chunkDate_dateS`; null for none
     * @return list<Document>
     */
    public function create(Document $page, array $chunks, array $metadata = [], ?\DateTimeImmutable $date = null): array
    {
        $pageFields = $page->getFields();
        $pageTitle = (string)($pageFields['title'] ?? '');
        $pageUrl = explode('#', (string)($pageFields['url'] ?? ''), 2)[0];
        $documents = [];
        foreach ($chunks as $index => $chunk) {
            $document = new Document();
            foreach ([...self::INHERITED_FIELDS, ...$metadata] as $name) {
                if (array_key_exists($name, $pageFields)) {
                    $document->setField($name, $pageFields[$name]);
                }
            }
            $headingPath = implode(' › ', $chunk->headingPath);
            $document->setField('id', sprintf('%s/chunk/%d', $pageFields['id'] ?? '', $index + 1));
            $document->setField('isChatbotChunk_boolS', true);
            $document->setField('chunkAnchor_stringS', $chunk->anchor);
            $document->setField('chunkPageDocument_stringS', (string)($pageFields['id'] ?? ''));
            $document->setField('pageTitle_stringS', $pageTitle);
            $document->setField('title', $headingPath !== '' ? $headingPath : $pageTitle);
            $document->setField('content', $chunk->text);
            $document->setField('url', $chunk->anchor === '' ? $pageUrl : $pageUrl . '#' . $chunk->anchor);
            $document->setField('vectorContent', implode(' › ', [$pageTitle, ...$chunk->headingPath]) . ': ' . $chunk->text);
            if ($date !== null) {
                $document->setField('chunkDate_dateS', $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\\TH:i:s\\Z'));
            }
            $documents[] = $document;
        }
        return $documents;
    }
}
