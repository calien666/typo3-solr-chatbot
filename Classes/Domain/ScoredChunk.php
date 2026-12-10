<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * A retrieved chunk with its fused score; higher is better.
 */
final readonly class ScoredChunk
{
    public function __construct(
        public RetrievedChunk $chunk,
        public float $score,
    ) {}
}
