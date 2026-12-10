<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * Indexed page documents of a site in one core that have no chunk.
 */
final readonly class ChunkCoverage
{
    /**
     * @param list<string> $sampleUrls Up to five of these page documents
     */
    public function __construct(
        public int $pagesWithoutChunks,
        public array $sampleUrls,
    ) {}
}
