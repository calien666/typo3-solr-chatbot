<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Retrieval;

use Calien\SolrChatbot\Domain\RetrievalConfiguration;

/**
 * Builds the parameters of the lexical edismax query of a question: the query fields, the minimum match and the boost
 * function. The question itself goes into the `question` parameter, which the query references, so the analyzers of
 * the core, with the stop words and synonyms maintained for its site, apply to it. Add the result to the parameters
 * of a select request.
 */
final readonly class LexicalQueryBuilder
{
    public function __construct(
        private RelevanceBoost $boost,
    ) {}

    /**
     * @return list<array{string, string}> Name and value of each parameter
     */
    public function parameters(string $question, RetrievalConfiguration $configuration): array
    {
        $localParameters = ['qf=$qf'];
        $parameters = [
            ['question', $question],
            ['qf', $configuration->queryFields],
        ];
        if ($configuration->minimumMatch !== '') {
            $localParameters[] = 'mm=$mm';
            $parameters[] = ['mm', $configuration->minimumMatch];
        }
        $boost = $this->boost->solrFunction($configuration);
        if ($boost !== '') {
            $localParameters[] = 'boost=$boost';
            $parameters[] = ['boost', $boost];
        }
        return [
            ['q', '{!edismax ' . implode(' ', $localParameters) . ' v=$question}'],
            ...$parameters,
        ];
    }
}
