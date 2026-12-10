<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\EventListener;

use ApacheSolrForTypo3\Solr\Event\Indexing\BeforeDocumentsAreIndexedEvent;
use Calien\SolrChatbot\Configuration\ChunkingConfigurationFactory;
use Calien\SolrChatbot\Indexing\CapturedPageHtml;
use Calien\SolrChatbot\Indexing\PageChunkIndexer;
use Calien\SolrChatbot\Solr\SolrCoreResolver;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Indexes the chunks of a page while EXT:solr indexes the page, for sites using the chatbot set. It runs after
 * EXT:solr's field processing, so the chunks copy the processed fields of the page document. A failure is logged and
 * never stops EXT:solr from indexing the page itself.
 */
#[AsEventListener('calien/solr-chatbot/chunk-indexing')]
final readonly class ChunkIndexingListener
{
    public function __construct(
        private CapturedPageHtml $capturedPageHtml,
        private ChunkingConfigurationFactory $configurationFactory,
        private SolrCoreResolver $solrCoreResolver,
        private PageChunkIndexer $pageChunkIndexer,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(BeforeDocumentsAreIndexedEvent $event): void
    {
        if ($event->getIndexQueueItem()->getType() !== 'pages') {
            return;
        }
        $site = $event->getSite();
        $pageUid = $event->getIndexQueueItem()->getRecordUid();
        $languageId = $event->getSiteLanguage()->getLanguageId();
        if (!$site->getSettings()->has('solrChatbot.enabled')) {
            return;
        }
        $html = $this->capturedPageHtml->take($pageUid, $languageId);
        try {
            $configuration = $this->configurationFactory->fromSiteSettings($site->getSettings());
            if ($configuration->enabled && $html === null) {
                $this->logger->warning('No page HTML was captured for page {pageUid} in language {languageId}; its chunks were left unchanged.', [
                    'pageUid' => $pageUid,
                    'languageId' => $languageId,
                ]);
                return;
            }
            $core = $this->solrCoreResolver->forSiteLanguage($site, $languageId);
            if ($core !== null) {
                $this->pageChunkIndexer->index($event->getDocument(), $html, $configuration, $core);
            }
        } catch (\Throwable $exception) {
            $this->logger->error('Chunks of page {pageUid} were not indexed: {message}', [
                'pageUid' => $pageUid,
                'languageId' => $languageId,
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);
        }
    }
}
