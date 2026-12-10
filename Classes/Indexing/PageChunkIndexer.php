<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Indexing;

use ApacheSolrForTypo3\Solr\System\Solr\Document\Document;
use Calien\SolrChatbot\Domain\ChunkingConfiguration;
use Calien\SolrChatbot\Domain\SolrCore;
use Calien\SolrChatbot\Solr\VectorDocumentWriter;

/**
 * Replaces the chunks of a page in Solr: removes the old ones, then writes the chunks of the page's current HTML.
 * With the chatbot disabled, it only removes them.
 */
final readonly class PageChunkIndexer
{
    public function __construct(
        private ChunkExtractor $extractor,
        private ChunkSizer $sizer,
        private ChunkDocumentFactory $documentFactory,
        private StaleChunkRemover $staleChunkRemover,
        private VectorDocumentWriter $writer,
    ) {}

    /**
     * @return int The number of chunks written
     */
    public function index(Document $page, ?string $html, ChunkingConfiguration $configuration, SolrCore $core): int
    {
        $documents = [];
        if ($configuration->enabled && $html !== null) {
            $elements = $this->extractor->extract($html, $configuration->elementIdPattern);
            $documents = $this->documentFactory->create($page, $this->sizer->size($elements, $configuration));
        }
        $this->staleChunkRemover->remove($core, (string)$page['id']);
        if ($documents !== []) {
            $this->writer->write($core, $documents);
        }
        return count($documents);
    }
}
