<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\EventListener;

use ApacheSolrForTypo3\Solr\Event\Indexing\BeforeDocumentsAreIndexedEvent;
use Calien\SolrChatbot\ChunkSource\ChunkSourceRegistry;
use Calien\SolrChatbot\Configuration\ChunkingConfigurationFactory;
use Calien\SolrChatbot\Domain\ChunkSourceContext;
use Calien\SolrChatbot\Exception\ChunkSourceUnavailableException;
use Calien\SolrChatbot\Indexing\CapturedPageHtml;
use Calien\SolrChatbot\Indexing\ChunkIndexer;
use Calien\SolrChatbot\Solr\SolrCoreResolver;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Context\Context;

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
        private ChunkSourceRegistry $sources,
        private SolrCoreResolver $solrCoreResolver,
        private ChunkIndexer $chunkIndexer,
        private Context $context,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(BeforeDocumentsAreIndexedEvent $event): void
    {
        $table = $event->getIndexQueueItem()->getType();
        if ($table !== 'pages') {
            return;
        }
        $site = $event->getSite();
        $uid = $event->getIndexQueueItem()->getRecordUid();
        $language = $event->getSiteLanguage();
        if (!$site->getSettings()->has('solrChatbot.enabled')) {
            return;
        }
        $html = $this->capturedPageHtml->take($uid, $language->getLanguageId());
        $logContext = [
            'record' => 'page',
            'uid' => $uid,
            'languageId' => $language->getLanguageId(),
        ];
        try {
            $configuration = $this->configurationFactory->fromSiteSettings($site->getSettings());
            $identifier = $configuration->pageSource;
            $source = $this->sources->get($identifier);
            if ($source === null) {
                $this->logger->error('Chunk source "{source}" of {record} {uid} is not registered; no chunks were written.', [...$logContext, 'source' => $identifier]);
                return;
            }
            $core = $this->solrCoreResolver->forSiteLanguage($site, $language->getLanguageId());
            if ($core === null) {
                return;
            }
            $context = new ChunkSourceContext(
                site: $site,
                language: $language,
                table: $table,
                uid: $uid,
                document: $event->getDocument(),
                chunking: $configuration,
                userGroups: $this->userGroups(),
                renderedHtml: $html,
            );
            $this->chunkIndexer->index($context, $configuration->enabled ? $source->texts($context) : [], $core);
        } catch (ChunkSourceUnavailableException $exception) {
            $this->logger->warning('{message} The chunks of {record} {uid} were left unchanged.', [...$logContext, 'message' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            $this->logger->error('Chunks of {record} {uid} were not indexed: {message}', [
                ...$logContext,
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);
        }
    }

    /**
     * @return list<int>
     */
    private function userGroups(): array
    {
        $groups = $this->context->getPropertyFromAspect('frontend.user', 'groupIds', [0, -1]);
        return is_array($groups) ? array_values(array_map(intval(...), $groups)) : [0, -1];
    }
}
