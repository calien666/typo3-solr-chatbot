<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Retrieval;

use Calien\SolrChatbot\Domain\RetrievalConfiguration;
use Calien\SolrChatbot\Domain\RetrievedChunk;
use Calien\SolrChatbot\Domain\ScoredChunk;

/**
 * Fuses ranked result lists with Reciprocal Rank Fusion: every chunk scores Σ 1 / (k + rank) over the lists it
 * appears in. Chunks with the same URL and content, such as the copies in the page documents of several frontend user
 * groups, count as one chunk with the best rank per list.
 */
final class ReciprocalRankFusion
{
    /**
     * @param list<list<RetrievedChunk>> $rankings Each list ordered best first
     * @return list<ScoredChunk> Ordered by score, highest first
     */
    public function fuse(array $rankings, RetrievalConfiguration $configuration): array
    {
        $chunks = [];
        $scores = [];
        foreach ($rankings as $ranking) {
            $seen = [];
            foreach ($ranking as $index => $chunk) {
                $key = $chunk->url . "\n" . $chunk->content;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $chunks[$key] ??= $chunk;
                $scores[$key] = ($scores[$key] ?? 0.0) + 1 / ($configuration->rankConstant + $index + 1);
            }
        }
        $result = [];
        foreach ($scores as $key => $score) {
            if ($score >= $configuration->minimumScore) {
                $result[] = new ScoredChunk($chunks[$key], $score);
            }
        }
        usort($result, static fn(ScoredChunk $a, ScoredChunk $b): int => $b->score <=> $a->score);
        return array_slice($result, 0, $configuration->resultCount);
    }
}
