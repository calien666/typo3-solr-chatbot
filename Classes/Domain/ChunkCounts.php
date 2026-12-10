<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * Counts of one site in one core.
 */
final readonly class ChunkCounts
{
    public function __construct(
        public string $coreName,
        public int $pageDocuments,
        public int $chunks,
        public int $pagesWithoutChunks,
    ) {}
}
