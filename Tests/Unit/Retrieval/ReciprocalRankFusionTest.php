<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Retrieval;

use Calien\SolrChatbot\Domain\RetrievalConfiguration;
use Calien\SolrChatbot\Domain\RetrievedChunk;
use Calien\SolrChatbot\Domain\ScoredChunk;
use Calien\SolrChatbot\Retrieval\ReciprocalRankFusion;
use Calien\SolrChatbot\Retrieval\RelevanceBoost;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ReciprocalRankFusionTest extends TestCase
{
    #[Test]
    public function chunkInBothListsRanksAboveTheBestChunkOfOneList(): void
    {
        $result = (new ReciprocalRankFusion(new RelevanceBoost()))->fuse([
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
        $result = (new ReciprocalRankFusion(new RelevanceBoost()))->fuse([
            [$this->chunk('a'), $this->chunk('b'), $this->chunk('c')],
        ], $this->configuration(resultCount: 2));

        $this->assertSame(['a', 'b'], $this->ids($result));
    }

    #[Test]
    public function chunksBelowTheMinimumScoreAreDropped(): void
    {
        $result = (new ReciprocalRankFusion(new RelevanceBoost()))->fuse([
            [$this->chunk('a'), $this->chunk('b')],
            [$this->chunk('a')],
        ], $this->configuration(minimumScore: 0.02));

        $this->assertSame(['a'], $this->ids($result));
    }

    #[Test]
    public function rankConstantIsConfigurable(): void
    {
        $result = (new ReciprocalRankFusion(new RelevanceBoost()))->fuse([
            [$this->chunk('a')],
        ], $this->configuration(rankConstant: 10));

        $this->assertEqualsWithDelta(1 / 11, $result[0]->score, 1e-12);
    }

    #[Test]
    public function identicalChunksOfOtherPageDocumentsAreMerged(): void
    {
        $public = $this->chunk('public', url: 'http://localhost/contracts#c11', content: 'Three months.');
        $member = $this->chunk('member', url: 'http://localhost/contracts#c11', content: 'Three months.');

        $result = (new ReciprocalRankFusion(new RelevanceBoost()))->fuse([
            [$public, $member, $this->chunk('b')],
            [$member],
        ], $this->configuration());

        $this->assertSame(['public', 'b'], $this->ids($result));
        $this->assertEqualsWithDelta(1 / 61 + 1 / 61, $result[0]->score, 1e-12);
    }

    #[Test]
    public function resultsCarryTheirRankInEachList(): void
    {
        $result = (new ReciprocalRankFusion(new RelevanceBoost()))->fuse([
            [$this->chunk('a'), $this->chunk('b'), $this->chunk('c')],
            [$this->chunk('d'), $this->chunk('e'), $this->chunk('a')],
        ], $this->configuration());

        $this->assertSame([0 => 1, 1 => 3], $result[0]->ranks);
        $this->assertSame([1 => 1], $result[1]->ranks);
        $this->assertSame([0 => 2], $result[2]->ranks);
    }

    #[Test]
    public function boostFactorReordersTheFusedResults(): void
    {
        $configuration = new RetrievalConfiguration(
            resultCount: 10,
            minimumScore: 0.0,
            rankConstant: 60,
            vectorTopK: 20,
            recencyWeight: 0.5,
            recencyHalfLife: 100,
        );
        $old = $this->chunk('old', date: new \DateTimeImmutable('2026-05-26 12:00:00 UTC'));
        $new = $this->chunk('new', date: new \DateTimeImmutable('2026-12-01 12:00:00 UTC'));

        $result = (new ReciprocalRankFusion(new RelevanceBoost()))->fuse([[$old, $new]], $configuration, new \DateTimeImmutable('2026-12-12 12:00:00 UTC'));

        $this->assertSame(['new', 'old'], $this->ids($result));
        $this->assertEqualsWithDelta(1 / 61 * (0.5 + 0.5 / 3), $result[1]->score, 1e-12);
    }

    #[Test]
    public function minimumScoreAppliesToTheBoostedScore(): void
    {
        $configuration = new RetrievalConfiguration(
            resultCount: 10,
            minimumScore: 0.01,
            rankConstant: 60,
            vectorTopK: 20,
            typeBoosts: ['pages' => 0.5],
        );

        $result = (new ReciprocalRankFusion(new RelevanceBoost()))->fuse([[$this->chunk('a')]], $configuration);

        $this->assertSame([], $result);
    }

    #[Test]
    public function noRankingsGiveNoResult(): void
    {
        $this->assertSame([], (new ReciprocalRankFusion(new RelevanceBoost()))->fuse([[], []], $this->configuration()));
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

    private function chunk(string $id, ?string $url = null, ?string $content = null, ?\DateTimeImmutable $date = null): RetrievedChunk
    {
        return new RetrievedChunk(
            id: $id,
            pageUid: 2,
            anchor: 'c' . $id,
            title: 'Title ' . $id,
            pageTitle: 'Contracts',
            url: $url ?? 'http://localhost/contracts#' . $id,
            content: $content ?? 'Content of ' . $id,
            type: 'pages',
            date: $date,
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
