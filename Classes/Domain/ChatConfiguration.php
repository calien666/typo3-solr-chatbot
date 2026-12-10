<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * How one site answers questions: chat model, prompt, input limits and rate limit. Build it with
 * ChatConfigurationFactory from the site settings. An empty no-answer text means the translated default.
 */
final readonly class ChatConfiguration
{
    public function __construct(
        public string $model,
        public string $systemPrompt,
        public string $noAnswerText,
        public int $maximumQuestionLength,
        public int $maximumHistoryTurns,
        public int $timeout,
        public int $rateLimit,
        public int $rateLimitInterval,
    ) {}
}
