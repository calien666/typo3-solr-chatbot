<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Fixtures;

use ApacheSolrForTypo3\Solr\Event\Indexing\BeforeDocumentsAreIndexedEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Copies what BeforeDocumentsAreIndexedEvent delivers for a record into the record document, field
 * chatbotProbe_textS, as JSON: item type and uid, site and language of the request, and the document's created field.
 */
#[AsEventListener('calien/solr-chatbot-record-probe')]
final readonly class RecordProbeListener
{
    public function __invoke(BeforeDocumentsAreIndexedEvent $event): void
    {
        $item = $event->getIndexQueueItem();
        if ($item->getType() === 'pages') {
            return;
        }
        $site = $event->getRequest()->getAttribute('site');
        $language = $event->getRequest()->getAttribute('language');
        $document = $event->getDocument();
        $document->setField('chatbotProbe_textS', (string)json_encode([
            'type' => $item->getType(),
            'uid' => $item->getRecordUid(),
            'site' => $site instanceof Site ? $site->getIdentifier() : null,
            'language' => $language instanceof SiteLanguage ? $language->getLanguageId() : null,
            'created' => $document->getFields()['created'] ?? null,
            'documents' => count($event->getDocuments()),
        ]));
    }
}
