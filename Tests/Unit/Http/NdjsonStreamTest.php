<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Http;

use Calien\SolrChatbot\Http\NdjsonStream;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class NdjsonStreamTest extends TestCase
{
    #[Test]
    public function emitWritesEveryLineAsSoonAsItIsProduced(): void
    {
        /** @var \ArrayObject<int|string, string> $output */
        $output = new \ArrayObject();
        $lines = (static function () use ($output): \Generator {
            yield "{\"type\":\"token\"}\n";
            $output['before second line'] = implode('', $output->getArrayCopy());
            yield "{\"type\":\"done\"}\n";
        })();
        ob_start(static function (string $chunk) use ($output): string {
            $output[] = $chunk;
            return '';
        });

        try {
            (new NdjsonStream($lines))->emit();
        } finally {
            ob_end_clean();
        }

        $this->assertSame("{\"type\":\"token\"}\n", $output['before second line']);
    }

    #[Test]
    public function readingTheStreamGivesAllLinesAndReadsThemOnlyOnce(): void
    {
        $lines = (static function (): \Generator {
            yield "a\n";
            yield "b\n";
        })();
        $stream = new NdjsonStream($lines);

        $this->assertSame("a\nb\n", (string)$stream);
        $stream->rewind();
        $this->assertSame("a\nb\n", $stream->getContents());
        $this->assertSame(4, $stream->getSize());
    }
}
