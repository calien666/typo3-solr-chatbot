<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Chat;

use Calien\SolrChatbot\Chat\CitationParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CitationParserTest extends TestCase
{
    /**
     * @param list<int> $expected
     */
    #[Test]
    #[DataProvider('citedAnswers')]
    public function citedNumbersAreTheCitedSourcesInAscendingOrder(string $answer, int $sourceCount, array $expected): void
    {
        $this->assertSame($expected, (new CitationParser())->citedNumbers($answer, $sourceCount));
    }

    public static function citedAnswers(): \Generator
    {
        yield 'one citation' => [
            'answer' => 'Three months [2].',
            'sourceCount' => 5,
            'expected' => [2],
        ];
        yield 'repeated and unordered citations' => [
            'answer' => 'Six months [3], before 2020 [1]. Fees apply [3][1].',
            'sourceCount' => 5,
            'expected' => [1, 3],
        ];
        yield 'several numbers in one bracket' => [
            'answer' => 'Both apply [1, 4] and [2,3].',
            'sourceCount' => 5,
            'expected' => [1, 2, 3, 4],
        ];
        yield 'numbers that were not given to the model' => [
            'answer' => 'Three months [0][2][6].',
            'sourceCount' => 5,
            'expected' => [2],
        ];
        yield 'no citation' => [
            'answer' => 'Three months.',
            'sourceCount' => 5,
            'expected' => [],
        ];
        yield 'brackets without a number' => [
            'answer' => 'Use the field [name] or [ ].',
            'sourceCount' => 5,
            'expected' => [],
        ];
    }

    #[Test]
    #[DataProvider('refusals')]
    public function answerBeingTheNoAnswerTextIsARefusal(string $answer): void
    {
        $this->assertTrue((new CitationParser())->isRefusal($answer, 'Sorry, I cannot answer this from the content of this website.'));
    }

    public static function refusals(): \Generator
    {
        yield 'exact text' => [
            'answer' => 'Sorry, I cannot answer this from the content of this website.',
        ];
        yield 'with citations' => [
            'answer' => 'Sorry, I cannot answer this from the content of this website. [1][2][3]',
        ];
        yield 'with other whitespace and case' => [
            'answer' => "  sorry, I cannot answer this\nfrom the content of this website.  ",
        ];
        yield 'without the final full stop' => [
            'answer' => 'Sorry, I cannot answer this from the content of this website',
        ];
    }

    #[Test]
    #[DataProvider('answers')]
    public function otherAnswerIsNoRefusal(string $answer, string $noAnswerText): void
    {
        $this->assertFalse((new CitationParser())->isRefusal($answer, $noAnswerText));
    }

    public static function answers(): \Generator
    {
        yield 'an answer' => [
            'answer' => 'Three months [1].',
            'noAnswerText' => 'Sorry, nothing found.',
        ];
        yield 'the no answer text followed by an answer' => [
            'answer' => 'Sorry, nothing found. But the notice period is three months [1].',
            'noAnswerText' => 'Sorry, nothing found.',
        ];
        yield 'an empty no answer text' => [
            'answer' => '',
            'noAnswerText' => '',
        ];
    }
}
