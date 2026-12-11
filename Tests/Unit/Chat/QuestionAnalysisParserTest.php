<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Chat;

use Calien\SolrChatbot\Chat\QuestionAnalysisParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class QuestionAnalysisParserTest extends TestCase
{
    #[Test]
    public function analysisMatchingTheSchemaGivesTheStandaloneQuestion(): void
    {
        $analysis = (new QuestionAnalysisParser())->parse('{"question": " How much does the contract cost? ", "route": "content"}', 'And how much?');

        $this->assertSame('How much does the contract cost?', $analysis->question);
        $this->assertSame('content', $analysis->route);
        $this->assertTrue($analysis->matchedSchema);
    }

    #[Test]
    #[DataProvider('outputNotMatchingTheSchema')]
    public function outputNotMatchingTheSchemaGivesTheOriginalQuestion(string $output): void
    {
        $analysis = (new QuestionAnalysisParser())->parse($output, 'And how much?');

        $this->assertSame('And how much?', $analysis->question);
        $this->assertSame('content', $analysis->route);
        $this->assertFalse($analysis->matchedSchema);
    }

    public static function outputNotMatchingTheSchema(): \Generator
    {
        yield 'plain text' => [
            'output' => 'How much does the contract cost?',
        ];
        yield 'JSON list' => [
            'output' => '["How much?"]',
        ];
        yield 'missing question' => [
            'output' => '{"route": "content"}',
        ];
        yield 'empty question' => [
            'output' => '{"question": "  ", "route": "content"}',
        ];
        yield 'question not a string' => [
            'output' => '{"question": 42, "route": "content"}',
        ];
        yield 'route not supported' => [
            'output' => '{"question": "How much?", "route": "recordQuery"}',
        ];
        yield 'missing route' => [
            'output' => '{"question": "How much?"}',
        ];
    }

    #[Test]
    public function schemaRequiresQuestionAndContentRoute(): void
    {
        $schema = (new QuestionAnalysisParser())->schema();

        $this->assertSame('object', $schema['type']);
        $this->assertSame(['question', 'route'], $schema['required']);
        $this->assertSame(['content'], $schema['properties']['route']['enum']);
        $this->assertSame('string', $schema['properties']['question']['type']);
    }
}
