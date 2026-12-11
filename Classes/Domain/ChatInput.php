<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * The validated body of a chat request.
 */
final readonly class ChatInput
{
    /**
     * @param list<ChatMessage> $history Oldest first
     */
    public function __construct(
        public string $question,
        public array $history,
    ) {}
}
