<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * The chat model's analysis of a follow-up question: the standalone question to retrieve with, and the route that
 * answers it. `matchedSchema` is false when the model's output was not usable and the original question is used.
 */
final readonly class QuestionAnalysis
{
    public function __construct(
        public string $question,
        public string $route,
        public bool $matchedSchema,
    ) {}
}
