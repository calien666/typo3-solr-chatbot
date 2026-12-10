<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * Where a visitor's question may find chunks: the core of the current language, the current site and the frontend
 * user groups of the visitor (0 and -1 for an anonymous visitor, 0, -2 and the group uids for a logged-in one).
 */
final readonly class RetrievalScope
{
    /**
     * @param list<int> $userGroups
     */
    public function __construct(
        public SolrCore $core,
        public string $siteHash,
        public array $userGroups,
    ) {}
}
