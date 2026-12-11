<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Chat;

use Calien\SolrChatbot\Domain\ChatInput;
use Calien\SolrChatbot\Domain\ChatMessage;
use Calien\SolrChatbot\Exception\InvalidChatInputException;

/**
 * Validates the JSON body of a chat request: `{"question": string, "history": [{"role": "user"|"assistant",
 * "content": string}, …]}`. A turn is a question and its answer, so the history may hold two messages per turn.
 */
final class ChatInputParser
{
    /**
     * @throws InvalidChatInputException
     */
    public function parse(string $body, int $maximumQuestionLength, int $maximumHistoryTurns): ChatInput
    {
        $data = json_decode($body, true);
        if (!is_array($data) || array_is_list($data)) {
            throw new InvalidChatInputException('The request body is not a JSON object.', 1796949042);
        }
        $question = is_string($data['question'] ?? null) ? trim($data['question']) : '';
        if ($question === '' || mb_strlen($question) > $maximumQuestionLength) {
            throw new InvalidChatInputException(sprintf('The question must have 1 to %d characters.', $maximumQuestionLength), 1796949043);
        }
        return new ChatInput($question, $this->history($data['history'] ?? [], $maximumHistoryTurns));
    }

    /**
     * @return list<ChatMessage>
     */
    private function history(mixed $history, int $maximumHistoryTurns): array
    {
        if (!is_array($history) || !array_is_list($history) || count($history) > 2 * $maximumHistoryTurns) {
            throw new InvalidChatInputException(sprintf('The history must be a list of at most %d turns.', $maximumHistoryTurns), 1796949044);
        }
        $messages = [];
        foreach ($history as $entry) {
            if (!is_array($entry) || count($entry) !== 2 || !in_array($entry['role'] ?? null, ['user', 'assistant'], true) || !is_string($entry['content'] ?? null)) {
                throw new InvalidChatInputException('A history entry must have only a role user or assistant and a content.', 1796949100);
            }
            $messages[] = new ChatMessage($entry['role'], $entry['content']);
        }
        return $messages;
    }
}
