<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Indexing;

use Calien\SolrChatbot\Domain\Chunk;
use Calien\SolrChatbot\Domain\ChunkingConfiguration;
use Calien\SolrChatbot\Domain\ContentElementDetection;
use Calien\SolrChatbot\Domain\ContentElementText;
use Calien\SolrChatbot\Domain\TextBlock;
use Calien\SolrChatbot\Indexing\ChunkSizer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ChunkSizerTest extends TestCase
{
    #[Test]
    public function elementWithinTheLimitsBecomesOneChunk(): void
    {
        $chunks = (new ChunkSizer())->size([
            new ContentElementText('c11', ['Notice period'], [
                new TextBlock('Notice period', true),
                new TextBlock('Three months to the end of a quarter.'),
            ]),
        ], $this->configuration());

        $this->assertEquals([
            new Chunk('c11', ['Notice period'], "Notice period\nThree months to the end of a quarter."),
        ], $chunks);
    }

    #[Test]
    public function veryShortElementIsAppendedToThePrecedingChunk(): void
    {
        $chunks = (new ChunkSizer())->size([
            new ContentElementText('c11', ['Notice period'], [
                new TextBlock('Notice period', true),
                new TextBlock('Three months to the end of a quarter.'),
            ]),
            new ContentElementText('c12', ['Questions?'], [
                new TextBlock('Questions?', true),
            ]),
        ], $this->configuration());

        $this->assertEquals([
            new Chunk('c11', ['Notice period'], "Notice period\nThree months to the end of a quarter.\nQuestions?"),
        ], $chunks);
    }

    #[Test]
    public function veryShortFirstElementStaysAChunk(): void
    {
        $chunks = (new ChunkSizer())->size([
            new ContentElementText('c10', ['Welcome'], [
                new TextBlock('Welcome', true),
            ]),
            new ContentElementText('c11', ['Notice period'], [
                new TextBlock('Notice period', true),
                new TextBlock('Three months to the end of a quarter.'),
            ]),
        ], $this->configuration());

        $this->assertSame(['c10', 'c11'], array_map(static fn(Chunk $chunk): string => $chunk->anchor, $chunks));
    }

    #[Test]
    public function veryShortElementIsNotAppendedBeyondTheMaximumLength(): void
    {
        $chunks = (new ChunkSizer())->size([
            new ContentElementText('c11', [], [
                new TextBlock(str_repeat('a', 90)),
            ]),
            new ContentElementText('c12', [], [
                new TextBlock('Short element'),
            ]),
        ], $this->configuration());

        $this->assertSame(['c11', 'c12'], array_map(static fn(Chunk $chunk): string => $chunk->anchor, $chunks));
    }

    #[Test]
    public function veryLongElementIsSplitAtItsSubheadings(): void
    {
        $chunks = (new ChunkSizer())->size([
            new ContentElementText('c20', ['Contracts'], [
                new TextBlock('Contracts', true),
                new TextBlock('Every contract runs for one year and renews itself.'),
                new TextBlock('Notice period', true),
                new TextBlock('Three months to the end of a quarter, in writing.'),
                new TextBlock('Cancellation fee', true),
                new TextBlock('There is no fee for a cancellation on time.'),
            ]),
        ], $this->configuration());

        $this->assertEquals([
            new Chunk('c20', ['Contracts'], "Contracts\nEvery contract runs for one year and renews itself."),
            new Chunk('c20', ['Contracts', 'Notice period'], "Notice period\nThree months to the end of a quarter, in writing."),
            new Chunk('c20', ['Contracts', 'Cancellation fee'], "Cancellation fee\nThere is no fee for a cancellation on time."),
        ], $chunks);
        $this->assertWithinMaximum($chunks);
    }

    #[Test]
    public function veryLongSectionIsSplitAtParagraphsWithOverlap(): void
    {
        $chunks = (new ChunkSizer())->size([
            new ContentElementText('c30', [], [
                new TextBlock('First paragraph tells how the contract starts and what it covers.'),
                new TextBlock('Second paragraph tells when the contract ends again.'),
            ]),
        ], $this->configuration());

        $this->assertCount(2, $chunks);
        $this->assertSame('First paragraph tells how the contract starts and what it covers.', $chunks[0]->text);
        $this->assertSame("it covers.\nSecond paragraph tells when the contract ends again.", $chunks[1]->text);
        $this->assertWithinMaximum($chunks);
    }

    #[Test]
    public function veryLongParagraphIsSplitBetweenWords(): void
    {
        $words = [];
        for ($number = 1; $number <= 40; $number++) {
            $words[] = 'word' . $number;
        }

        $chunks = (new ChunkSizer())->size([
            new ContentElementText('c40', [], [
                new TextBlock(implode(' ', $words)),
            ]),
        ], $this->configuration());

        $this->assertGreaterThan(2, count($chunks));
        $this->assertWithinMaximum($chunks);
        foreach ($chunks as $chunk) {
            $this->assertMatchesRegularExpression('/^(word[0-9]+)( word[0-9]+)*$/', $chunk->text);
        }
        $this->assertStringStartsWith('word1 ', $chunks[0]->text);
        $this->assertStringEndsWith(' word40', $chunks[array_key_last($chunks)]->text);
    }

    private function configuration(): ChunkingConfiguration
    {
        return new ChunkingConfiguration(
            enabled: true,
            detection: ContentElementDetection::Auto,
            elementAttribute: 'id',
            elementPattern: '/^c[0-9]+$/',
            headingFallback: false,
            minimumLength: 20,
            maximumLength: 100,
            overlap: 10,
        );
    }

    /**
     * @param list<Chunk> $chunks
     */
    private function assertWithinMaximum(array $chunks): void
    {
        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(100, mb_strlen($chunk->text), $chunk->text);
        }
    }
}
