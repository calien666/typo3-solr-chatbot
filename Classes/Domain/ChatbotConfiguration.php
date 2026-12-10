<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * Chatbot settings of one site. Build it with ChatbotConfigurationFactory from the site settings.
 */
final readonly class ChatbotConfiguration
{
    public function __construct(
        public string $ollamaUrl,
        public string $embeddingModel,
    ) {}
}
