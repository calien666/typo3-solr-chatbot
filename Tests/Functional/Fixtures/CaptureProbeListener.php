<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Fixtures;

use ApacheSolrForTypo3\Solr\Event\Indexing\BeforePageDocumentIsProcessedForIndexingEvent;
use Calien\SolrChatbot\Indexing\CapturedPageHtml;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Copies the HTML captured for the indexed page into the page document, field chatbotProbe_textS.
 */
#[AsEventListener('calien/solr-chatbot-capture-probe')]
final readonly class CaptureProbeListener
{
    public function __construct(
        private CapturedPageHtml $capturedPageHtml,
    ) {}

    public function __invoke(BeforePageDocumentIsProcessedForIndexingEvent $event): void
    {
        $html = $this->capturedPageHtml->take(
            $event->getIndexQueueItem()->getRecordUid(),
            $event->getSiteLanguage()->getLanguageId()
        );
        $event->getDocument()->setField('chatbotProbe_textS', $html ?? 'nothing captured');
    }
}
