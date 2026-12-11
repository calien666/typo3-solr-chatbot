<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * A visitor's question with the conversation so far, limited to what the visitor may see.
 */
final readonly class ChatRequest
{
    /**
     * @param list<ChatMessage> $history Oldest first, as sent by the client
     */
    public function __construct(
        public string $question,
        public array $history,
        public RetrievalScope $scope,
    ) {}
}
