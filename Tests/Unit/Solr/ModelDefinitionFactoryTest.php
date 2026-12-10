<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Solr;

use Calien\SolrChatbot\Domain\ChatbotConfiguration;
use Calien\SolrChatbot\Solr\ModelDefinitionFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ModelDefinitionFactoryTest extends TestCase
{
    #[Test]
    public function definitionFromSiteSettings(): void
    {
        $configuration = new ChatbotConfiguration(ollamaUrl: 'http://ollama:11434', embeddingModel: 'embeddinggemma');

        $definition = (new ModelDefinitionFactory())->fromConfiguration($configuration);

        $this->assertSame(
            [
                'class' => 'dev.langchain4j.model.openai.OpenAiEmbeddingModel',
                'name' => 'language-models',
                'params' => [
                    'baseUrl' => 'http://ollama:11434/v1',
                    'apiKey' => 'ollama',
                    'modelName' => 'embeddinggemma',
                ],
            ],
            json_decode((string)json_encode($definition), true)
        );
    }

    #[Test]
    #[DataProvider('trailingSlashDataProvider')]
    public function trailingSlashInTheOllamaUrl(string $ollamaUrl, string $expectedBaseUrl): void
    {
        $configuration = new ChatbotConfiguration(ollamaUrl: $ollamaUrl, embeddingModel: 'embeddinggemma');

        $definition = (new ModelDefinitionFactory())->fromConfiguration($configuration);

        $this->assertSame($expectedBaseUrl, $definition->baseUrl);
    }

    public static function trailingSlashDataProvider(): \Generator
    {
        yield 'one trailing slash' => [
            'ollamaUrl' => 'http://ollama:11434/',
            'expectedBaseUrl' => 'http://ollama:11434/v1',
        ];
        yield 'several trailing slashes' => [
            'ollamaUrl' => 'http://ollama:11434//',
            'expectedBaseUrl' => 'http://ollama:11434/v1',
        ];
        yield 'path behind a proxy' => [
            'ollamaUrl' => 'https://proxy.example.com/ollama/',
            'expectedBaseUrl' => 'https://proxy.example.com/ollama/v1',
        ];
    }
}
