<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Retrieval;

use Calien\SolrChatbot\Domain\RetrievalConfiguration;
use Calien\SolrChatbot\Retrieval\LexicalQueryBuilder;
use Calien\SolrChatbot\Retrieval\RelevanceBoost;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LexicalQueryBuilderTest extends TestCase
{
    #[Test]
    public function untunedQuerySearchesTheQuestionInTheQueryFields(): void
    {
        $parameters = (new LexicalQueryBuilder(new RelevanceBoost()))->parameters('How long is the notice period?', self::configuration());

        $this->assertSame([
            ['q', '{!edismax qf=$qf v=$question}'],
            ['question', 'How long is the notice period?'],
            ['qf', 'title content'],
        ], $parameters);
    }

    #[Test]
    public function questionIsLeftToTheAnalyzersOfTheCore(): void
    {
        $parameters = (new LexicalQueryBuilder(new RelevanceBoost()))->parameters('Was gibt es Neues auf der Website?', self::configuration());

        $this->assertContains(['question', 'Was gibt es Neues auf der Website?'], $parameters);
    }

    #[Test]
    public function minimumMatchAndBoostAreSentWhenConfigured(): void
    {
        $configuration = self::configuration(
            queryFields: 'title^2 content',
            minimumMatch: '2<-1 5<75%',
            typeBoosts: ['tx_news_domain_model_news' => 1.5],
        );

        $parameters = (new LexicalQueryBuilder(new RelevanceBoost()))->parameters('notice period', $configuration);

        $this->assertSame([
            ['q', '{!edismax qf=$qf mm=$mm boost=$boost v=$question}'],
            ['question', 'notice period'],
            ['qf', 'title^2 content'],
            ['mm', '2<-1 5<75%'],
            ['boost', "if(termfreq(type,'tx_news_domain_model_news'),1.5,1)"],
        ], $parameters);
    }

    /**
     * @param array<string, float> $typeBoosts
     */
    private static function configuration(string $queryFields = 'title content', string $minimumMatch = '', array $typeBoosts = []): RetrievalConfiguration
    {
        return new RetrievalConfiguration(
            resultCount: 5,
            minimumScore: 0.0,
            rankConstant: 60,
            vectorTopK: 20,
            queryFields: $queryFields,
            minimumMatch: $minimumMatch,
            typeBoosts: $typeBoosts,
        );
    }
}
