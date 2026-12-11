<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\EventListener;

use ApacheSolrForTypo3\Solr\Event\Indexing\BeforeDocumentsAreIndexedEvent;
use ApacheSolrForTypo3\Solr\System\Solr\Document\Document;
use Calien\SolrChatbot\ChunkSource\ChunkSourceRegistry;
use Calien\SolrChatbot\Configuration\ChunkingConfigurationFactory;
use Calien\SolrChatbot\Configuration\RecordChunkMappingFactory;
use Calien\SolrChatbot\Domain\ChunkSourceContext;
use Calien\SolrChatbot\Exception\ChunkSourceUnavailableException;
use Calien\SolrChatbot\Indexing\CapturedPageHtml;
use Calien\SolrChatbot\Indexing\ChunkIndexer;
use Calien\SolrChatbot\Solr\SolrCoreResolver;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Context\Context;

/**
 * Indexes the chunks of a page or record while EXT:solr indexes it, for sites using the chatbot set: pages with the
 * chunk source of the site setting `solrChatbot.chunking.pageSource`, records with the source of their index queue
 * configuration's `chatbot` block, records without one not at all. It runs after EXT:solr's field processing, so the
 * chunks copy the processed fields of the document. A failure is logged and never stops EXT:solr from indexing the
 * page or record itself.
 */
#[AsEventListener('calien/solr-chatbot/chunk-indexing')]
final readonly class ChunkIndexingListener
{
    public function __construct(
        private CapturedPageHtml $capturedPageHtml,
        private ChunkingConfigurationFactory $configurationFactory,
        private RecordChunkMappingFactory $mappingFactory,
        private ChunkSourceRegistry $sources,
        private SolrCoreResolver $solrCoreResolver,
        private ChunkIndexer $chunkIndexer,
        private Context $context,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(BeforeDocumentsAreIndexedEvent $event): void
    {
        $site = $event->getSite();
        if (!$site->getSettings()->has('solrChatbot.enabled')) {
            return;
        }
        $item = $event->getIndexQueueItem();
        $languageId = $event->getSiteLanguage()->getLanguageId();
        $html = $item->getType() === 'pages' ? $this->capturedPageHtml->take($item->getRecordUid(), $languageId) : null;
        $logContext = [
            'record' => $item->getType() === 'pages' ? 'page' : $item->getType(),
            'uid' => $item->getRecordUid(),
            'languageId' => $languageId,
        ];
        try {
            $context = $this->sourceContext($event, $html);
            if ($context === null) {
                return;
            }
            $identifier = $context->mapping->source ?? $context->chunking->pageSource;
            $source = $this->sources->get($identifier);
            if ($source === null) {
                $this->logger->error('Chunk source "{source}" of {record} {uid} is not registered; no chunks were written.', [...$logContext, 'source' => $identifier]);
                return;
            }
            $core = $this->solrCoreResolver->forSiteLanguage($site, $languageId);
            if ($core !== null) {
                $this->chunkIndexer->index($context, $context->chunking->enabled ? $source->texts($context) : [], $core);
            }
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
     * @return ChunkSourceContext|null null for a record whose index queue configuration has no chatbot block
     */
    private function sourceContext(BeforeDocumentsAreIndexedEvent $event, ?string $html): ?ChunkSourceContext
    {
        $item = $event->getIndexQueueItem();
        $isPage = $item->getType() === 'pages';
        $mapping = $isPage ? null : $this->mappingFactory->forItem($item);
        if (!$isPage && $mapping === null) {
            return null;
        }
        return new ChunkSourceContext(
            site: $event->getSite(),
            language: $event->getSiteLanguage(),
            table: $item->getType(),
            uid: $item->getRecordUid(),
            document: $event->getDocument(),
            chunking: $this->configurationFactory->fromSiteSettings($event->getSite()->getSettings()),
            userGroups: $isPage ? $this->visitorGroups() : $this->recordGroups($event->getDocument()),
            mapping: $mapping,
            renderedHtml: $html,
        );
    }

    /**
     * @return list<int> The frontend user groups EXT:solr set for the page document variant being rendered
     */
    private function visitorGroups(): array
    {
        $groups = $this->context->getPropertyFromAspect('frontend.user', 'groupIds', [0, -1]);
        return is_array($groups) ? array_values(array_map(intval(...), $groups)) : [0, -1];
    }

    /**
     * The frontend user groups of the record's access: EXT:solr writes the record's fe_group as `r:<groups>`.
     *
     * @return list<int> [0] for a public record
     */
    private function recordGroups(Document $document): array
    {
        $access = $document['access'] ?? '';
        $access = is_array($access) ? (string)($access[0] ?? '') : (string)$access;
        $groups = [];
        foreach (explode(',', str_starts_with($access, 'r:') ? substr($access, 2) : '') as $group) {
            if (trim($group) !== '') {
                $groups[] = (int)$group;
            }
        }
        return $groups === [] ? [0] : $groups;
    }
}
