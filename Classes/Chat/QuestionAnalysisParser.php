<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Chat;

use Calien\SolrChatbot\Domain\QuestionAnalysis;

/**
 * Reads the chat model's analysis of a follow-up question. Pass schema() as the format of the analysis request;
 * output that does not match it gives the original question, so a confused model never stops an answer.
 */
final class QuestionAnalysisParser
{
    public const ROUTE_CONTENT = 'content';

    /**
     * @return array{type: string, properties: array{question: array{type: string}, route: array{type: string, enum: list<string>}}, required: list<string>}
     */
    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'question' => [
                    'type' => 'string',
                ],
                'route' => [
                    'type' => 'string',
                    'enum' => [
                        self::ROUTE_CONTENT,
                    ],
                ],
            ],
            'required' => [
                'question',
                'route',
            ],
        ];
    }

    public function parse(string $output, string $originalQuestion): QuestionAnalysis
    {
        $decoded = json_decode($output, true);
        $question = is_array($decoded) && is_string($decoded['question'] ?? null) ? trim($decoded['question']) : '';
        $route = is_array($decoded) ? ($decoded['route'] ?? null) : null;
        if ($question === '' || $route !== self::ROUTE_CONTENT) {
            return new QuestionAnalysis($originalQuestion, self::ROUTE_CONTENT, false);
        }
        return new QuestionAnalysis($question, self::ROUTE_CONTENT, true);
    }
}
