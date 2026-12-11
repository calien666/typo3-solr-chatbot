<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Indexing;

use Calien\SolrChatbot\Domain\ChunkSourceContext;
use Calien\SolrChatbot\Domain\ContentElementText;
use Calien\SolrChatbot\Domain\SolrCore;
use Calien\SolrChatbot\Event\AfterChunkDocumentsCreatedEvent;
use Calien\SolrChatbot\Event\ModifyContentElementTextEvent;
use Calien\SolrChatbot\Solr\VectorDocumentWriter;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Replaces the chunks of a page or record document in Solr: removes the old ones, then writes the chunks of the texts
 * its chunk source read. With the chatbot disabled, it only removes them.
 */
final readonly class ChunkIndexer
{
    public function __construct(
        private ChunkSizer $sizer,
        private ChunkDocumentFactory $documentFactory,
        private ChunkDateResolver $dateResolver,
        private StaleChunkRemover $staleChunkRemover,
        private VectorDocumentWriter $writer,
        private EventDispatcherInterface $eventDispatcher,
    ) {}

    /**
     * @param list<ContentElementText> $texts
     * @return int The number of chunks written
     */
    public function index(ChunkSourceContext $context, array $texts, SolrCore $core): int
    {
        $documents = [];
        if ($context->chunking->enabled) {
            $kept = [];
            foreach ($texts as $text) {
                $event = new ModifyContentElementTextEvent($text, $context);
                $this->eventDispatcher->dispatch($event);
                if ($event->getText() !== null) {
                    $kept[] = $event->getText();
                }
            }
            $documents = $this->documentFactory->create(
                $context->document,
                $this->sizer->size($kept, $context->chunking),
                $context->mapping->metadata ?? [],
                $this->dateResolver->resolve($context),
            );
            $event = new AfterChunkDocumentsCreatedEvent($documents, $context);
            $this->eventDispatcher->dispatch($event);
            $documents = $event->getDocuments();
        }
        $this->staleChunkRemover->remove($core, (string)$context->document['id']);
        if ($documents !== []) {
            $this->writer->write($core, $documents);
        }
        return count($documents);
    }
}
