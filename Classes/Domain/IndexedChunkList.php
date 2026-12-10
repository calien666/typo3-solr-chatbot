<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * One page of the chunks of a page document. Pages are counted from 1.
 */
final readonly class IndexedChunkList
{
    /**
     * @param list<IndexedChunk> $chunks
     */
    public function __construct(
        public int $total,
        public int $page,
        public int $pageSize,
        public array $chunks,
    ) {}

    public function pageCount(): int
    {
        return max(1, (int)ceil($this->total / $this->pageSize));
    }
}
