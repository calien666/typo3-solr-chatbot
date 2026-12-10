<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Overview;

use ApacheSolrForTypo3\Solr\Domain\Site\SiteHashService;
use Calien\SolrChatbot\Domain\OverviewSelection;
use Calien\SolrChatbot\Domain\PageDocumentChunks;
use Calien\SolrChatbot\Domain\PageOverview;
use Calien\SolrChatbot\Domain\SiteOverview;
use Calien\SolrChatbot\Exception\SolrCoreNotReachableException;
use Calien\SolrChatbot\Exception\SolrQueryFailedException;
use Calien\SolrChatbot\Solr\IndexOverviewClient;
use Calien\SolrChatbot\Solr\SolrCoreResolver;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Builds what the backend overview shows. Both methods return null when the selected language has no Solr core.
 */
final readonly class IndexOverviewService
{
    public function __construct(
        private SiteHashService $siteHashService,
        private SolrCoreResolver $solrCoreResolver,
        private IndexOverviewClient $client,
    ) {}

    /**
     * @throws SolrCoreNotReachableException
     * @throws SolrQueryFailedException
     */
    public function page(Site $site, OverviewSelection $selection): ?PageOverview
    {
        $core = $this->solrCoreResolver->forSiteLanguage($site, $selection->languageId);
        if ($core === null) {
            return null;
        }
        $documents = [];
        foreach ($this->client->pageDocuments($core, $this->siteHashService->getSiteHash($site), $selection->pageUid) as $document) {
            $page = $document->id === $selection->documentId ? $selection->chunkPage : 1;
            $documents[] = new PageDocumentChunks($document, $this->client->chunks($core, $document->id, $page));
        }
        return new PageOverview($core->name, $documents);
    }

    /**
     * @throws SolrCoreNotReachableException
     * @throws SolrQueryFailedException
     */
    public function site(Site $site, OverviewSelection $selection): ?SiteOverview
    {
        $listCore = $this->solrCoreResolver->forSiteLanguage($site, $selection->languageId);
        if ($listCore === null) {
            return null;
        }
        $siteHash = $this->siteHashService->getSiteHash($site);
        $cores = [];
        foreach ($this->solrCoreResolver->forSite($site) as $core) {
            $cores[] = $this->client->counts($core, $siteHash);
        }
        return new SiteOverview($cores, $listCore->name, $this->client->pagesWithoutChunks($listCore, $siteHash, $selection->listPage));
    }
}
