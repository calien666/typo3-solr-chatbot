<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Retrieval;

use Calien\SolrChatbot\Domain\RetrievalConfiguration;
use Calien\SolrChatbot\Domain\RetrievedChunk;
use Calien\SolrChatbot\Retrieval\RelevanceBoost;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RelevanceBoostTest extends TestCase
{
    private const NOW = '2026-12-12 12:00:00 UTC';

    #[Test]
    public function withoutBoostsThereIsNoFunction(): void
    {
        $this->assertSame('', (new RelevanceBoost())->solrFunction(self::configuration()));
    }

    #[Test]
    public function recencyFunctionHalvesAtTheHalfLife(): void
    {
        $function = (new RelevanceBoost())->solrFunction(self::configuration(recencyWeight: 0.3, recencyHalfLife: 180));

        $this->assertSame(
            'sum(0.7,product(0.3,if(exists(chunkDate_dateS),recip(div(abs(ms(NOW/HOUR,chunkDate_dateS)),86400000),1,180,180),0)))',
            $function
        );
    }

    #[Test]
    public function typeBoostsAreMultiplied(): void
    {
        $function = (new RelevanceBoost())->solrFunction(self::configuration(typeBoosts: [
            'tx_news_domain_model_news' => 1.5,
            'pages' => 0.8,
        ]));

        $this->assertSame("product(if(termfreq(type,'tx_news_domain_model_news'),1.5,1),if(termfreq(type,'pages'),0.8,1))", $function);
    }

    #[Test]
    public function typeAndRecencyBoostsAreMultiplied(): void
    {
        $function = (new RelevanceBoost())->solrFunction(self::configuration(typeBoosts: ['tx_news_domain_model_news' => 2.0], recencyWeight: 1.0));

        $this->assertSame(
            "product(if(termfreq(type,'tx_news_domain_model_news'),2,1),sum(0,product(1,if(exists(chunkDate_dateS),recip(div(abs(ms(NOW/HOUR,chunkDate_dateS)),86400000),1,365,365),0))))",
            $function
        );
    }

    #[Test]
    #[DataProvider('factorsDataProvider')]
    public function factorMatchesTheSolrFunction(?string $date, string $type, float $expected): void
    {
        $configuration = self::configuration(typeBoosts: ['tx_news_domain_model_news' => 1.5], recencyWeight: 0.5, recencyHalfLife: 100);
        $chunk = self::chunk($type, $date === null ? null : new \DateTimeImmutable($date));

        $factor = (new RelevanceBoost())->factor($chunk, $configuration, new \DateTimeImmutable(self::NOW));

        $this->assertEqualsWithDelta($expected, $factor, 1e-9);
    }

    public static function factorsDataProvider(): \Generator
    {
        yield 'page of today' => [
            'date' => self::NOW,
            'type' => 'pages',
            'expected' => 1.0,
        ];
        yield 'page one half-life old' => [
            'date' => '2026-09-03 12:00:00 UTC',
            'type' => 'pages',
            'expected' => 0.5 + 0.5 / 2,
        ];
        yield 'page two half-lives old' => [
            'date' => '2026-05-26 12:00:00 UTC',
            'type' => 'pages',
            'expected' => 0.5 + 0.5 / 3,
        ];
        yield 'event one half-life ahead counts like one half-life old' => [
            'date' => '2027-03-22 12:00:00 UTC',
            'type' => 'pages',
            'expected' => 0.5 + 0.5 / 2,
        ];
        yield 'page without date' => [
            'date' => null,
            'type' => 'pages',
            'expected' => 0.5,
        ];
        yield 'news of today' => [
            'date' => self::NOW,
            'type' => 'tx_news_domain_model_news',
            'expected' => 1.5,
        ];
        yield 'news without date' => [
            'date' => null,
            'type' => 'tx_news_domain_model_news',
            'expected' => 0.75,
        ];
    }

    #[Test]
    public function withoutBoostsEveryFactorIsOne(): void
    {
        $factor = (new RelevanceBoost())->factor(self::chunk('pages', null), self::configuration(), new \DateTimeImmutable(self::NOW));

        $this->assertSame(1.0, $factor);
    }

    /**
     * @param array<string, float> $typeBoosts
     */
    private static function configuration(array $typeBoosts = [], float $recencyWeight = 0.0, int $recencyHalfLife = 365): RetrievalConfiguration
    {
        return new RetrievalConfiguration(
            resultCount: 5,
            minimumScore: 0.0,
            rankConstant: 60,
            vectorTopK: 20,
            typeBoosts: $typeBoosts,
            recencyWeight: $recencyWeight,
            recencyHalfLife: $recencyHalfLife,
        );
    }

    private static function chunk(string $type, ?\DateTimeImmutable $date): RetrievedChunk
    {
        return new RetrievedChunk('a', 2, 'c1', 'Title', 'Page', 'http://localhost/page#c1', 'Content', $type, $date);
    }
}
