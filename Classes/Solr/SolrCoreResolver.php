<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Solr;

use ApacheSolrForTypo3\Solr\ConnectionManager;
use ApacheSolrForTypo3\Solr\Domain\Site\SiteRepository;
use Calien\SolrChatbot\Domain\SolrCore;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Lists the Solr cores of all languages of a site, each core once.
 */
final readonly class SolrCoreResolver
{
    public function __construct(
        private SiteRepository $siteRepository,
        private ConnectionManager $connectionManager,
    ) {}

    /**
     * @return list<SolrCore>
     */
    public function forSite(Site $site): array
    {
        $solrSite = $this->siteRepository->getSiteByRootPageId($site->getRootPageId());
        if ($solrSite === null) {
            return [];
        }
        $cores = [];
        foreach ($this->connectionManager->getConnectionsBySite($solrSite) as $connection) {
            $endpoint = $connection->getEndpoint('write');
            $authentication = $endpoint->getAuthentication();
            $cores[$endpoint->getCoreBaseUri()] = new SolrCore(
                name: (string)$endpoint->getCore(),
                coreUri: $endpoint->getCoreBaseUri(),
                coreAdminUri: $endpoint->getV1BaseUri() . 'admin/cores',
                username: (string)($authentication['username'] ?? ''),
                password: (string)($authentication['password'] ?? ''),
            );
        }
        return array_values($cores);
    }
}
