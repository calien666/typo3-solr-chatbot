<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Event;

use ApacheSolrForTypo3\Solr\System\Solr\Document\Document;
use Calien\SolrChatbot\Domain\ChunkSourceContext;

/**
 * Dispatched with the chunk documents of a page or record before they are written to Solr. Add fields, for example
 * for retrieval filters, or replace the list. Keep the fields the documents inherit from their page or record, which
 * EXT:solr's garbage collection and the chatbot's access filters rely on.
 */
final class AfterChunkDocumentsCreatedEvent
{
    /**
     * @param list<Document> $documents
     */
    public function __construct(
        private array $documents,
        private readonly ChunkSourceContext $context,
    ) {}

    /**
     * @return list<Document>
     */
    public function getDocuments(): array
    {
        return $this->documents;
    }

    /**
     * @param list<Document> $documents
     */
    public function setDocuments(array $documents): void
    {
        $this->documents = $documents;
    }

    public function getContext(): ChunkSourceContext
    {
        return $this->context;
    }
}
