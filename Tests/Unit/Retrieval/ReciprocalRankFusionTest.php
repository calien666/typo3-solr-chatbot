<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Retrieval;

use Calien\SolrChatbot\Domain\RetrievalConfiguration;
use Calien\SolrChatbot\Domain\RetrievedChunk;
use Calien\SolrChatbot\Domain\ScoredChunk;
use Calien\SolrChatbot\Retrieval\ReciprocalRankFusion;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ReciprocalRankFusionTest extends TestCase
{
    #[Test]
    public function chunkInBothListsRanksAboveTheBestChunkOfOneList(): void
    {
        $result = (new ReciprocalRankFusion())->fuse([
            [$this->chunk('a'), $this->chunk('b'), $this->chunk('c')],
            [$this->chunk('d'), $this->chunk('e'), $this->chunk('a')],
        ], $this->configuration());

        $this->assertSame(['a', 'd', 'b', 'e', 'c'], $this->ids($result));
        $this->assertEqualsWithDelta(1 / 61 + 1 / 63, $result[0]->score, 1e-12);
        $this->assertEqualsWithDelta(1 / 61, $result[1]->score, 1e-12);
    }

    #[Test]
    public function onlyTheConfiguredNumberOfChunksIsReturned(): void
    {
        $result = (new ReciprocalRankFusion())->fuse([
            [$this->chunk('a'), $this->chunk('b'), $this->chunk('c')],
        ], $this->configuration(resultCount: 2));

        $this->assertSame(['a', 'b'], $this->ids($result));
    }

    #[Test]
    public function chunksBelowTheMinimumScoreAreDropped(): void
    {
        $result = (new ReciprocalRankFusion())->fuse([
            [$this->chunk('a'), $this->chunk('b')],
            [$this->chunk('a')],
        ], $this->configuration(minimumScore: 0.02));

        $this->assertSame(['a'], $this->ids($result));
    }

    #[Test]
    public function rankConstantIsConfigurable(): void
    {
        $result = (new ReciprocalRankFusion())->fuse([
            [$this->chunk('a')],
        ], $this->configuration(rankConstant: 10));

        $this->assertEqualsWithDelta(1 / 11, $result[0]->score, 1e-12);
    }

    #[Test]
    public function identicalChunksOfOtherPageDocumentsAreMerged(): void
    {
        $public = $this->chunk('public', url: 'http://localhost/contracts#c11', content: 'Three months.');
        $member = $this->chunk('member', url: 'http://localhost/contracts#c11', content: 'Three months.');

        $result = (new ReciprocalRankFusion())->fuse([
            [$public, $member, $this->chunk('b')],
            [$member],
        ], $this->configuration());

        $this->assertSame(['public', 'b'], $this->ids($result));
        $this->assertEqualsWithDelta(1 / 61 + 1 / 61, $result[0]->score, 1e-12);
    }

    #[Test]
    public function noRankingsGiveNoResult(): void
    {
        $this->assertSame([], (new ReciprocalRankFusion())->fuse([[], []], $this->configuration()));
    }

    private function configuration(int $resultCount = 10, float $minimumScore = 0.0, int $rankConstant = 60): RetrievalConfiguration
    {
        return new RetrievalConfiguration(
            resultCount: $resultCount,
            minimumScore: $minimumScore,
            rankConstant: $rankConstant,
            vectorTopK: 20,
        );
    }

    private function chunk(string $id, ?string $url = null, ?string $content = null): RetrievedChunk
    {
        return new RetrievedChunk(
            id: $id,
            pageUid: 2,
            anchor: 'c' . $id,
            title: 'Title ' . $id,
            pageTitle: 'Contracts',
            url: $url ?? 'http://localhost/contracts#' . $id,
            content: $content ?? 'Content of ' . $id,
        );
    }

    /**
     * @param list<ScoredChunk> $result
     * @return list<string>
     */
    private function ids(array $result): array
    {
        return array_map(static fn(ScoredChunk $scored): string => $scored->chunk->id, $result);
    }
}
