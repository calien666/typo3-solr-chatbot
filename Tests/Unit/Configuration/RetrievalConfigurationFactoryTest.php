<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Configuration;

use Calien\SolrChatbot\Configuration\RetrievalConfigurationFactory;
use Calien\SolrChatbot\Exception\InvalidSiteSettingException;
use Calien\SolrChatbot\Exception\MissingSiteSettingException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Settings\Settings;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;
use TYPO3\CMS\Core\Utility\ArrayUtility;

final class RetrievalConfigurationFactoryTest extends TestCase
{
    #[Test]
    public function configurationCarriesTheRetrievalSettingsOfTheSite(): void
    {
        $settings = SiteSettings::createFromSettingsTree(self::settings());

        $configuration = (new RetrievalConfigurationFactory())->fromSiteSettings($settings);

        $this->assertSame(5, $configuration->resultCount);
        $this->assertSame(0.0, $configuration->minimumScore);
        $this->assertSame(60, $configuration->rankConstant);
        $this->assertSame(20, $configuration->vectorTopK);
    }

    #[Test]
    public function tuningSettingsAreRead(): void
    {
        $settings = self::withLists(self::settings(tuning: [
            'queryFields' => ' title^2  content^0.5 ',
            'minimumMatch' => ' 2<-1 5<75% ',
            'recencyWeight' => 0.5,
            'recencyHalfLife' => 180,
        ]), [
            'solrChatbot.retrieval.typeBoosts' => ['tx_news_domain_model_news:1.5', ' pages : 0.8 '],
        ]);

        $configuration = (new RetrievalConfigurationFactory())->fromSiteSettings($settings);

        $this->assertSame('title^2 content^0.5', $configuration->queryFields);
        $this->assertSame('2<-1 5<75%', $configuration->minimumMatch);
        $this->assertSame([
            'tx_news_domain_model_news' => 1.5,
            'pages' => 0.8,
        ], $configuration->typeBoosts);
        $this->assertSame(0.5, $configuration->recencyWeight);
        $this->assertSame(180, $configuration->recencyHalfLife);
    }

    #[Test]
    #[DataProvider('minimumMatchDataProvider')]
    public function solrMinimumMatchValueIsAccepted(string $minimumMatch): void
    {
        $settings = SiteSettings::createFromSettingsTree(self::settings(tuning: ['minimumMatch' => $minimumMatch]));

        $this->assertSame($minimumMatch, (new RetrievalConfigurationFactory())->fromSiteSettings($settings)->minimumMatch);
    }

    public static function minimumMatchDataProvider(): \Generator
    {
        yield 'count' => ['minimumMatch' => '2'];
        yield 'negative count' => ['minimumMatch' => '-1'];
        yield 'percentage' => ['minimumMatch' => '75%'];
        yield 'negative percentage' => ['minimumMatch' => '-25%'];
        yield 'one condition' => ['minimumMatch' => '3<90%'];
        yield 'two conditions' => ['minimumMatch' => '2<-1 5<75%'];
    }

    #[Test]
    public function withoutTuningSettingsTheQueryIsUntuned(): void
    {
        $configuration = (new RetrievalConfigurationFactory())->fromSiteSettings(SiteSettings::createFromSettingsTree(self::settings()));

        $this->assertSame('title content', $configuration->queryFields);
        $this->assertSame('', $configuration->minimumMatch);
        $this->assertSame([], $configuration->typeBoosts);
        $this->assertSame(0.0, $configuration->recencyWeight);
    }

    #[Test]
    public function missingSettingIsRejected(): void
    {
        $tree = self::settings();
        unset($tree['solrChatbot']['retrieval']['rankConstant']);

        $this->expectException(MissingSiteSettingException::class);
        $this->expectExceptionCode(1796944133);

        (new RetrievalConfigurationFactory())->fromSiteSettings(SiteSettings::createFromSettingsTree($tree));
    }

    /**
     * @param array<string, mixed> $tree
     */
    #[Test]
    #[DataProvider('inconsistentSettingsDataProvider')]
    public function inconsistentSettingsAreRejected(array $tree, int $expectedCode): void
    {
        $this->expectException(InvalidSiteSettingException::class);
        $this->expectExceptionCode($expectedCode);

        (new RetrievalConfigurationFactory())->fromSiteSettings(SiteSettings::createFromSettingsTree($tree));
    }

    #[Test]
    #[DataProvider('invalidTypeBoostsDataProvider')]
    public function invalidTypeBoostIsRejected(string $typeBoost): void
    {
        $settings = self::withLists(self::settings(), [
            'solrChatbot.retrieval.typeBoosts' => [$typeBoost],
        ]);

        $this->expectException(InvalidSiteSettingException::class);
        $this->expectExceptionCode(1797031675);

        (new RetrievalConfigurationFactory())->fromSiteSettings($settings);
    }

    public static function invalidTypeBoostsDataProvider(): \Generator
    {
        yield 'type boost without factor' => [
            'typeBoost' => 'tx_news_domain_model_news',
        ];
        yield 'type boost of zero' => [
            'typeBoost' => 'pages:0',
        ];
        yield 'type with a quote' => [
            'typeBoost' => "pages'):2",
        ];
    }

    public static function inconsistentSettingsDataProvider(): \Generator
    {
        yield 'no result' => [
            'tree' => self::settings(resultCount: 0),
            'expectedCode' => 1796944134,
        ];
        yield 'vector query finds fewer chunks than the result count' => [
            'tree' => self::settings(resultCount: 10, vectorTopK: 5),
            'expectedCode' => 1796944134,
        ];
        yield 'rank constant zero' => [
            'tree' => self::settings(rankConstant: 0),
            'expectedCode' => 1796944135,
        ];
        yield 'negative minimum score' => [
            'tree' => self::settings(minimumScore: -0.1),
            'expectedCode' => 1796944136,
        ];
        yield 'local parameters in the query fields' => [
            'tree' => self::settings(tuning: ['queryFields' => 'title} {!lucene']),
            'expectedCode' => 1797031673,
        ];
        yield 'no query field' => [
            'tree' => self::settings(tuning: ['queryFields' => ' ']),
            'expectedCode' => 1797031673,
        ];
        yield 'minimum match with a parameter reference' => [
            'tree' => self::settings(tuning: ['minimumMatch' => '$other']),
            'expectedCode' => 1797031674,
        ];
        yield 'minimum match with a condition but no value' => [
            'tree' => self::settings(tuning: ['minimumMatch' => '5<']),
            'expectedCode' => 1797031674,
        ];
        yield 'minimum match with a doubled condition' => [
            'tree' => self::settings(tuning: ['minimumMatch' => '2<<1']),
            'expectedCode' => 1797031674,
        ];
        yield 'minimum match of a percent sign alone' => [
            'tree' => self::settings(tuning: ['minimumMatch' => '%']),
            'expectedCode' => 1797031674,
        ];
        yield 'recency weight above 1' => [
            'tree' => self::settings(tuning: ['recencyWeight' => 1.5]),
            'expectedCode' => 1797031676,
        ];
        yield 'negative recency weight' => [
            'tree' => self::settings(tuning: ['recencyWeight' => -0.1]),
            'expectedCode' => 1797031676,
        ];
        yield 'half-life below one day' => [
            'tree' => self::settings(tuning: ['recencyWeight' => 0.5, 'recencyHalfLife' => 0]),
            'expectedCode' => 1797031678,
        ];
    }

    /**
     * Site settings as the core resolves them for a site with the chatbot set, where stringlist values stay lists.
     *
     * @param array<string, mixed> $tree
     * @param array<string, list<string>> $lists Setting values by identifier
     */
    private static function withLists(array $tree, array $lists): SiteSettings
    {
        return SiteSettings::create(new Settings([...ArrayUtility::flattenPlain($tree), ...$lists]));
    }

    /**
     * @param array<string, mixed> $tuning Further retrieval settings
     * @return array<string, mixed>
     */
    private static function settings(int $resultCount = 5, float $minimumScore = 0.0, int $rankConstant = 60, int $vectorTopK = 20, array $tuning = []): array
    {
        return [
            'solrChatbot' => [
                'retrieval' => [
                    'resultCount' => $resultCount,
                    'minimumScore' => $minimumScore,
                    'rankConstant' => $rankConstant,
                    'vectorTopK' => $vectorTopK,
                    ...$tuning,
                ],
            ],
        ];
    }
}
