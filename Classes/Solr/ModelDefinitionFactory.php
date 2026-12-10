<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Solr;

use Calien\SolrChatbot\Domain\ChatbotConfiguration;
use Calien\SolrChatbot\Domain\ModelDefinition;

/**
 * Builds the model definition that lets Solr's language-models module reach Ollama through its
 * OpenAI-compatible API. The name is the one EXT:solr's textToVector chain and vector queries use.
 */
final class ModelDefinitionFactory
{
    public function fromConfiguration(ChatbotConfiguration $configuration): ModelDefinition
    {
        return new ModelDefinition(
            class: 'dev.langchain4j.model.openai.OpenAiEmbeddingModel',
            name: 'language-models',
            baseUrl: rtrim($configuration->ollamaUrl, '/') . '/v1',
            // Placeholder: Ollama ignores the key, the model definition must not leave it empty.
            apiKey: 'ollama',
            modelName: $configuration->embeddingModel,
        );
    }
}
