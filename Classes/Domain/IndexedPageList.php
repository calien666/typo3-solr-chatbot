<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * One page of a list of indexed pages. Pages are counted from 1.
 */
final readonly class IndexedPageList
{
    /**
     * @param list<IndexedPage> $pages
     */
    public function __construct(
        public int $total,
        public int $page,
        public int $pageSize,
        public array $pages,
    ) {}

    public function pageCount(): int
    {
        return max(1, (int)ceil($this->total / $this->pageSize));
    }
}
