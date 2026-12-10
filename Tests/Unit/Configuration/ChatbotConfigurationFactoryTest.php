<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Configuration;

use Calien\SolrChatbot\Configuration\ChatbotConfigurationFactory;
use Calien\SolrChatbot\Exception\MissingSiteSettingException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;

final class ChatbotConfigurationFactoryTest extends TestCase
{
    #[Test]
    public function configurationCarriesTheOllamaSettingsOfTheSite(): void
    {
        $settings = SiteSettings::createFromSettingsTree([
            'solrChatbot' => [
                'ollama' => [
                    'url' => 'http://ollama:11434',
                    'embeddingModel' => 'embeddinggemma',
                ],
            ],
        ]);

        $configuration = (new ChatbotConfigurationFactory())->fromSiteSettings($settings);

        $this->assertSame('http://ollama:11434', $configuration->ollamaUrl);
        $this->assertSame('embeddinggemma', $configuration->embeddingModel);
    }

    #[Test]
    public function surroundingWhitespaceIsRemoved(): void
    {
        $settings = SiteSettings::createFromSettingsTree([
            'solrChatbot' => [
                'ollama' => [
                    'url' => ' http://ollama:11434 ',
                    'embeddingModel' => " embeddinggemma\n",
                ],
            ],
        ]);

        $configuration = (new ChatbotConfigurationFactory())->fromSiteSettings($settings);

        $this->assertSame('http://ollama:11434', $configuration->ollamaUrl);
        $this->assertSame('embeddinggemma', $configuration->embeddingModel);
    }

    /**
     * @param array<string, mixed> $ollama
     */
    #[Test]
    #[DataProvider('incompleteSettingsDataProvider')]
    public function missingSettingIsRejected(array $ollama): void
    {
        $settings = SiteSettings::createFromSettingsTree([
            'solrChatbot' => [
                'ollama' => $ollama,
            ],
        ]);

        $this->expectException(MissingSiteSettingException::class);
        $this->expectExceptionCode(1796940380);

        (new ChatbotConfigurationFactory())->fromSiteSettings($settings);
    }

    public static function incompleteSettingsDataProvider(): \Generator
    {
        yield 'url missing' => [
            'ollama' => [
                'embeddingModel' => 'embeddinggemma',
            ],
        ];
        yield 'url empty' => [
            'ollama' => [
                'url' => '  ',
                'embeddingModel' => 'embeddinggemma',
            ],
        ];
        yield 'embedding model missing' => [
            'ollama' => [
                'url' => 'http://ollama:11434',
            ],
        ];
        yield 'embedding model not a string' => [
            'ollama' => [
                'url' => 'http://ollama:11434',
                'embeddingModel' => ['embeddinggemma'],
            ],
        ];
    }
}
