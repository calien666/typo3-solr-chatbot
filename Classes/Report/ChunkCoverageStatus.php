<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Report;

use ApacheSolrForTypo3\Solr\Domain\Site\SiteHashService;
use Calien\SolrChatbot\Domain\ChunkCoverage;
use Calien\SolrChatbot\Exception\SolrCoreNotReachableException;
use Calien\SolrChatbot\Exception\SolrQueryFailedException;
use Calien\SolrChatbot\Solr\ChunkCoverageClient;
use Calien\SolrChatbot\Solr\SolrCoreResolver;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Status;
use TYPO3\CMS\Reports\StatusProviderInterface;

/**
 * Lists, per site with the chatbot enabled and per Solr core, the indexed pages that have no chunk, in the reports
 * module. A site package that does not render ids matching solrChatbot.chunking.elementPattern shows up here.
 */
final readonly class ChunkCoverageStatus implements StatusProviderInterface
{
    public function __construct(
        private SiteFinder $siteFinder,
        private SiteHashService $siteHashService,
        private SolrCoreResolver $solrCoreResolver,
        private ChunkCoverageClient $client,
    ) {}

    public function getLabel(): string
    {
        return 'Solr Chatbot chunks';
    }

    /**
     * @return list<Status>
     */
    public function getStatus(): array
    {
        $statuses = [];
        foreach ($this->siteFinder->getAllSites() as $site) {
            if (!$site->getSettings()->get('solrChatbot.enabled', false)) {
                continue;
            }
            $siteHash = $this->siteHashService->getSiteHash($site);
            foreach ($this->solrCoreResolver->forSite($site) as $core) {
                $title = sprintf('Site %s, core %s: pages without chunks', $site->getIdentifier(), $core->name);
                try {
                    $statuses[] = $this->coverageStatus($title, $this->client->coverage($core, $siteHash));
                } catch (SolrCoreNotReachableException|SolrQueryFailedException $exception) {
                    $statuses[] = new Status($title, 'unknown', $exception->getMessage(), ContextualFeedbackSeverity::ERROR);
                }
            }
        }
        return $statuses;
    }

    private function coverageStatus(string $title, ChunkCoverage $coverage): Status
    {
        if ($coverage->pagesWithoutChunks === 0) {
            return new Status($title, '0', 'Every indexed page has chunks.', ContextualFeedbackSeverity::OK);
        }
        $pagesWithChunks = $coverage->pageDocuments - $coverage->pagesWithoutChunks;
        if ($pagesWithChunks * 10 <= $coverage->pageDocuments) {
            return new Status(
                $title,
                (string)$coverage->pagesWithoutChunks,
                sprintf(
                    'Only %d of %d indexed pages have chunks, so the chatbot can hardly answer. Pages without chunks: %s. Check that solrChatbot.chunking.elementAttribute and solrChatbot.chunking.elementPattern match the content elements the site renders, then reindex.',
                    $pagesWithChunks,
                    $coverage->pageDocuments,
                    implode(', ', $coverage->sampleUrls)
                ),
                ContextualFeedbackSeverity::WARNING
            );
        }
        return new Status(
            $title,
            (string)$coverage->pagesWithoutChunks,
            sprintf(
                '%d of %d indexed pages have no chunks, for example pages with only a plugin, a form or images: %s.',
                $coverage->pagesWithoutChunks,
                $coverage->pageDocuments,
                implode(', ', $coverage->sampleUrls)
            ),
            ContextualFeedbackSeverity::INFO
        );
    }
}
