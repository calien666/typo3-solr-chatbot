<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * One page of a list of indexed pages. Pages are counted from 1.
 */
final readonly class IndexedPageList
{
    public int $pageCount;

    /** Number of the previous page, 0 on the first page */
    public int $previousPage;

    /** Number of the next page, 0 on the last page */
    public int $nextPage;

    /**
     * @param list<IndexedPage> $pages
     */
    public function __construct(
        public int $total,
        public int $page,
        public int $pageSize,
        public array $pages,
    ) {
        $this->pageCount = max(1, (int)ceil($total / $pageSize));
        $this->previousPage = $page > 1 ? $page - 1 : 0;
        $this->nextPage = $page < $this->pageCount ? $page + 1 : 0;
    }
}
