<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * A retrieved chunk with its fused score; higher is better.
 */
final readonly class ScoredChunk
{
    /**
     * @param array<int, int> $ranks The 1-based rank of the chunk per result list it was found in, keyed by the
     *                               position of the list in the fusion (RetrievalService::LEXICAL, ::VECTOR)
     */
    public function __construct(
        public RetrievedChunk $chunk,
        public float $score,
        public array $ranks = [],
    ) {}
}
