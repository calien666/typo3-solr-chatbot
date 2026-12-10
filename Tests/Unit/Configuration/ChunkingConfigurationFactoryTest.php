<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Configuration;

use Calien\SolrChatbot\Configuration\ChunkingConfigurationFactory;
use Calien\SolrChatbot\Exception\InvalidSiteSettingException;
use Calien\SolrChatbot\Exception\MissingSiteSettingException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;

final class ChunkingConfigurationFactoryTest extends TestCase
{
    #[Test]
    public function configurationCarriesTheChunkingSettingsOfTheSite(): void
    {
        $settings = SiteSettings::createFromSettingsTree(self::settings());

        $configuration = (new ChunkingConfigurationFactory())->fromSiteSettings($settings);

        $this->assertTrue($configuration->enabled);
        $this->assertSame('/^c[0-9]+$/', $configuration->elementIdPattern);
        $this->assertSame(200, $configuration->minimumLength);
        $this->assertSame(1500, $configuration->maximumLength);
        $this->assertSame(150, $configuration->overlap);
    }

    #[Test]
    public function disabledChatbotIsReported(): void
    {
        $settings = SiteSettings::createFromSettingsTree(self::settings(enabled: false));

        $this->assertFalse((new ChunkingConfigurationFactory())->fromSiteSettings($settings)->enabled);
    }

    #[Test]
    public function missingSettingIsRejected(): void
    {
        $tree = self::settings();
        unset($tree['solrChatbot']['chunking']['maximumLength']);
        $settings = SiteSettings::createFromSettingsTree($tree);

        $this->expectException(MissingSiteSettingException::class);
        $this->expectExceptionCode(1796941463);

        (new ChunkingConfigurationFactory())->fromSiteSettings($settings);
    }

    /**
     * @param array<string, mixed> $tree
     */
    #[Test]
    #[DataProvider('inconsistentSettingsDataProvider')]
    public function inconsistentSettingsAreRejected(array $tree, int $expectedCode): void
    {
        $settings = SiteSettings::createFromSettingsTree($tree);

        $this->expectException(InvalidSiteSettingException::class);
        $this->expectExceptionCode($expectedCode);

        (new ChunkingConfigurationFactory())->fromSiteSettings($settings);
    }

    public static function inconsistentSettingsDataProvider(): \Generator
    {
        yield 'id pattern is no regular expression' => [
            'tree' => self::settings(elementIdPattern: '^c[0-9]+$'),
            'expectedCode' => 1796941464,
        ];
        yield 'minimum length is zero' => [
            'tree' => self::settings(minimumLength: 0),
            'expectedCode' => 1796941467,
        ];
        yield 'minimum length is not below the maximum' => [
            'tree' => self::settings(minimumLength: 1500),
            'expectedCode' => 1796941467,
        ];
        yield 'overlap is negative' => [
            'tree' => self::settings(overlap: -1),
            'expectedCode' => 1796941468,
        ];
        yield 'overlap is half of the maximum length' => [
            'tree' => self::settings(overlap: 750),
            'expectedCode' => 1796941468,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function settings(
        bool $enabled = true,
        string $elementIdPattern = '/^c[0-9]+$/',
        int $minimumLength = 200,
        int $overlap = 150,
    ): array {
        return [
            'solrChatbot' => [
                'enabled' => $enabled,
                'chunking' => [
                    'elementIdPattern' => $elementIdPattern,
                    'minimumLength' => $minimumLength,
                    'maximumLength' => 1500,
                    'overlap' => $overlap,
                ],
            ],
        ];
    }
}
