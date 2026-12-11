<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Configuration;

use Calien\SolrChatbot\Configuration\ChunkingConfigurationFactory;
use Calien\SolrChatbot\Domain\ContentElementDetection;
use Calien\SolrChatbot\Exception\InvalidSiteSettingException;
use Calien\SolrChatbot\Exception\MissingSiteSettingException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Settings\Settings;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;
use TYPO3\CMS\Core\Utility\ArrayUtility;

final class ChunkingConfigurationFactoryTest extends TestCase
{
    #[Test]
    public function configurationCarriesTheChunkingSettingsOfTheSite(): void
    {
        $settings = SiteSettings::createFromSettingsTree(self::settings());

        $configuration = (new ChunkingConfigurationFactory())->fromSiteSettings($settings);

        $this->assertTrue($configuration->enabled);
        $this->assertSame('/^c[0-9]+$/', $configuration->elementPattern);
        $this->assertSame(ContentElementDetection::Auto, $configuration->detection);
        $this->assertSame('id', $configuration->elementAttribute);
        $this->assertFalse($configuration->headingFallback);
        $this->assertSame(200, $configuration->minimumLength);
        $this->assertSame(1500, $configuration->maximumLength);
        $this->assertSame(150, $configuration->overlap);
    }

    /**
     * @param array<string, mixed> $tree
     */
    #[Test]
    #[DataProvider('validAttributesDataProvider')]
    public function attributesThatMarkElementsAreAccepted(array $tree, string $expectedAttribute, ContentElementDetection $expectedDetection): void
    {
        $configuration = (new ChunkingConfigurationFactory())->fromSiteSettings(SiteSettings::createFromSettingsTree($tree));

        $this->assertSame($expectedAttribute, $configuration->elementAttribute);
        $this->assertSame($expectedDetection, $configuration->detection);
    }

    public static function validAttributesDataProvider(): \Generator
    {
        yield 'class names' => [
            'tree' => self::settings(detection: 'wrapper', elementAttribute: 'class'),
            'expectedAttribute' => 'class',
            'expectedDetection' => ContentElementDetection::Wrapper,
        ];
        yield 'data attribute' => [
            'tree' => self::settings(detection: 'anchor', elementAttribute: 'data-content-element'),
            'expectedAttribute' => 'data-content-element',
            'expectedDetection' => ContentElementDetection::Anchor,
        ];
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
        yield 'pattern is no regular expression' => [
            'tree' => self::settings(elementPattern: '^c[0-9]+$'),
            'expectedCode' => 1796941464,
        ];
        yield 'unknown detection mode' => [
            'tree' => self::settings(detection: 'markup'),
            'expectedCode' => 1796945395,
        ];
        yield 'attribute that cannot mark an element' => [
            'tree' => self::settings(elementAttribute: 'title'),
            'expectedCode' => 1796945396,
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

    #[Test]
    public function pagesUseTheRenderedHtmlOfAllColumnsWithoutFurtherSettings(): void
    {
        $configuration = (new ChunkingConfigurationFactory())->fromSiteSettings(SiteSettings::createFromSettingsTree(self::settings()));

        $this->assertSame('renderedHtml', $configuration->pageSource);
        $this->assertSame([], $configuration->colPos);
        $this->assertSame([], $configuration->typeFields);
    }

    #[Test]
    public function contentElementSettingsAreRead(): void
    {
        $settings = self::withLists([
            'solrChatbot.chunking.pageSource' => 'contentElements',
            'solrChatbot.chunking.colPos' => ['0', ' 2 '],
            'solrChatbot.chunking.typeFields' => ['faq: question, answer', 'product_teaser:tx_product_claim'],
        ]);

        $configuration = (new ChunkingConfigurationFactory())->fromSiteSettings($settings);

        $this->assertSame('contentElements', $configuration->pageSource);
        $this->assertSame([0, 2], $configuration->colPos);
        $this->assertSame([
            'faq' => ['question', 'answer'],
            'product_teaser' => ['tx_product_claim'],
        ], $configuration->typeFields);
    }

    /**
     * @param list<string> $colPos
     * @param list<string> $typeFields
     */
    #[Test]
    #[DataProvider('invalidContentElementSettingsDataProvider')]
    public function invalidContentElementSettingsAreRejected(array $colPos, array $typeFields, int $expectedCode): void
    {
        $settings = self::withLists([
            'solrChatbot.chunking.colPos' => $colPos,
            'solrChatbot.chunking.typeFields' => $typeFields,
        ]);

        $this->expectException(InvalidSiteSettingException::class);
        $this->expectExceptionCode($expectedCode);

        (new ChunkingConfigurationFactory())->fromSiteSettings($settings);
    }

    public static function invalidContentElementSettingsDataProvider(): \Generator
    {
        yield 'column that is no number' => [
            'colPos' => ['main'],
            'typeFields' => [],
            'expectedCode' => 1796951396,
        ];
        yield 'type without fields' => [
            'colPos' => [],
            'typeFields' => ['faq:'],
            'expectedCode' => 1796951397,
        ];
        yield 'fields without type' => [
            'colPos' => [],
            'typeFields' => ['question, answer'],
            'expectedCode' => 1796951397,
        ];
    }

    /**
     * Site settings as the core resolves them for a site with the chatbot set, where stringlist values stay lists.
     *
     * @param array<string, mixed> $values Setting values by identifier
     */
    private static function withLists(array $values): SiteSettings
    {
        return SiteSettings::create(new Settings([...ArrayUtility::flattenPlain(self::settings()), ...$values]));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function settings(
        bool $enabled = true,
        string $elementPattern = '/^c[0-9]+$/',
        string $detection = 'auto',
        string $elementAttribute = 'id',
        int $minimumLength = 200,
        int $overlap = 150,
    ): array {
        return [
            'solrChatbot' => [
                'enabled' => $enabled,
                'chunking' => [
                    'detection' => $detection,
                    'elementAttribute' => $elementAttribute,
                    'elementPattern' => $elementPattern,
                    'headingFallback' => false,
                    'minimumLength' => $minimumLength,
                    'maximumLength' => 1500,
                    'overlap' => $overlap,
                ],
            ],
        ];
    }
}
