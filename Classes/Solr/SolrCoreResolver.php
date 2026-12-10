<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Solr;

use ApacheSolrForTypo3\Solr\ConnectionManager;
use ApacheSolrForTypo3\Solr\Domain\Site\SiteRepository;
use ApacheSolrForTypo3\Solr\NoSolrConnectionFoundException;
use ApacheSolrForTypo3\Solr\System\Solr\SolrConnection;
use Calien\SolrChatbot\Domain\SolrCore;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Finds the Solr cores of a site through EXT:solr's write connections.
 */
final readonly class SolrCoreResolver
{
    public function __construct(
        private SiteRepository $siteRepository,
        private ConnectionManager $connectionManager,
    ) {}

    /**
     * @return list<SolrCore> The cores of all languages, each core once
     */
    public function forSite(Site $site): array
    {
        $solrSite = $this->siteRepository->getSiteByRootPageId($site->getRootPageId());
        if ($solrSite === null) {
            return [];
        }
        $cores = [];
        foreach ($this->connectionManager->getConnectionsBySite($solrSite) as $connection) {
            $core = $this->fromConnection($connection);
            $cores[$core->coreUri] = $core;
        }
        return array_values($cores);
    }

    /**
     * @return SolrCore|null The core of the language, null when the language has no Solr connection
     */
    public function forSiteLanguage(Site $site, int $languageId): ?SolrCore
    {
        try {
            return $this->fromConnection($this->connectionManager->getConnectionByTypo3Site($site, $languageId));
        } catch (NoSolrConnectionFoundException) {
            return null;
        }
    }

    private function fromConnection(SolrConnection $connection): SolrCore
    {
        $endpoint = $connection->getEndpoint('write');
        $authentication = $endpoint->getAuthentication();
        return new SolrCore(
            name: (string)$endpoint->getCore(),
            coreUri: $endpoint->getCoreBaseUri(),
            solrUri: $endpoint->getV1BaseUri(),
            username: (string)($authentication['username'] ?? ''),
            password: (string)($authentication['password'] ?? ''),
        );
    }
}
