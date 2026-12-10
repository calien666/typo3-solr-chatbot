<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * The chunk counts of a site per core, and one page of the pages without chunks in the core of one language.
 */
final readonly class SiteOverview
{
    /**
     * @param list<ChunkCounts> $cores
     */
    public function __construct(
        public array $cores,
        public string $listCoreName,
        public IndexedPageList $pagesWithoutChunks,
    ) {}
}
