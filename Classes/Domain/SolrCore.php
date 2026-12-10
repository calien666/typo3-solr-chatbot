<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * One Solr core of a site, addressed through EXT:solr's write connection. Both URIs end with a slash.
 */
final readonly class SolrCore
{
    public function __construct(
        public string $name,
        public string $coreUri,
        public string $solrUri,
        public string $username,
        public string $password,
    ) {}
}
