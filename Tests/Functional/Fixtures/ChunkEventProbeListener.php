<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Fixtures;

use Calien\SolrChatbot\Event\AfterChunkDocumentsCreatedEvent;
use Calien\SolrChatbot\Event\ModifyContentElementTextEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Drops the text of content element c12 and adds the field chatbotProbe_stringS to every chunk document.
 */
final readonly class ChunkEventProbeListener
{
    #[AsEventListener('calien/solr-chatbot-chunk-event-probe/text')]
    public function dropText(ModifyContentElementTextEvent $event): void
    {
        if ($event->getText()?->anchor === 'c12') {
            $event->setText(null);
        }
    }

    #[AsEventListener('calien/solr-chatbot-chunk-event-probe/documents')]
    public function addField(AfterChunkDocumentsCreatedEvent $event): void
    {
        foreach ($event->getDocuments() as $document) {
            $document->setField('chatbotProbe_stringS', 'added by ' . $event->getContext()->table);
        }
    }
}
