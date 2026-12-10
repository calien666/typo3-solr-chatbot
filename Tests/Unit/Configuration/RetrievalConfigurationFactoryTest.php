<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Configuration;

use Calien\SolrChatbot\Configuration\RetrievalConfigurationFactory;
use Calien\SolrChatbot\Exception\InvalidSiteSettingException;
use Calien\SolrChatbot\Exception\MissingSiteSettingException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;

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
    }

    /**
     * @return array<string, mixed>
     */
    private static function settings(int $resultCount = 5, float $minimumScore = 0.0, int $rankConstant = 60, int $vectorTopK = 20): array
    {
        return [
            'solrChatbot' => [
                'retrieval' => [
                    'resultCount' => $resultCount,
                    'minimumScore' => $minimumScore,
                    'rankConstant' => $rankConstant,
                    'vectorTopK' => $vectorTopK,
                ],
            ],
        ];
    }
}
