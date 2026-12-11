<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Chat;

use Calien\SolrChatbot\Domain\ChatbotConfiguration;
use Calien\SolrChatbot\Domain\ChatConfiguration;
use Calien\SolrChatbot\Domain\ChatMessage;
use Calien\SolrChatbot\Exception\ChatModelFailedException;

/**
 * Sends messages to the chat model. Implement it to answer with another model server.
 */
interface ChatClientInterface
{
    /**
     * @param list<ChatMessage> $messages
     * @return \Generator<int, string> The text of the answer, piece by piece as the model writes it
     * @throws ChatModelFailedException also after pieces were yielded, when the answer breaks off
     */
    public function stream(ChatbotConfiguration $server, ChatConfiguration $chat, array $messages): \Generator;

    /**
     * @param list<ChatMessage> $messages
     * @param array<string, mixed> $format JSON schema the answer must match; empty for free text
     * @throws ChatModelFailedException
     */
    public function complete(ChatbotConfiguration $server, ChatConfiguration $chat, array $messages, array $format = []): string;
}
