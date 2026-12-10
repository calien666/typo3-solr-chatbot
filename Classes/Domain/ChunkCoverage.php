<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * How many indexed page documents of a site in one core exist and how many of them have no chunk.
 */
final readonly class ChunkCoverage
{
    /**
     * @param list<string> $sampleUrls Up to five of these page documents
     */
    public function __construct(
        public int $pageDocuments,
        public int $pagesWithoutChunks,
        public array $sampleUrls,
    ) {}
}
