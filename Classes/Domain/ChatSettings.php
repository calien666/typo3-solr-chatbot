<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * Everything ChatService needs from the site settings to answer a question.
 */
final readonly class ChatSettings
{
    public function __construct(
        public ChatbotConfiguration $server,
        public ChatConfiguration $chat,
        public RetrievalConfiguration $retrieval,
    ) {}
}
