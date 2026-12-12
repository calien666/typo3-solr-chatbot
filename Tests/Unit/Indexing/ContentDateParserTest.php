<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Indexing;

use Calien\SolrChatbot\Indexing\ContentDateParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ContentDateParserTest extends TestCase
{
    #[Test]
    #[DataProvider('datesDataProvider')]
    public function columnValueBecomesTheDate(mixed $value, string $expected): void
    {
        $date = (new ContentDateParser())->parse($value);

        $this->assertSame($expected, $date?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'));
    }

    public static function datesDataProvider(): \Generator
    {
        yield 'Unix timestamp' => [
            'value' => 1772356500,
            'expected' => '2026-03-01T09:15:00Z',
        ];
        yield 'Unix timestamp as string, as SQLite returns it' => [
            'value' => '1772356500',
            'expected' => '2026-03-01T09:15:00Z',
        ];
        yield 'timestamp before 1970' => [
            'value' => -86400,
            'expected' => '1969-12-31T00:00:00Z',
        ];
    }

    #[Test]
    #[DataProvider('timeZonesDataProvider')]
    public function dateColumnStaysTheSameDayFromUtcMinus11ToPlus11(string $timeZone): void
    {
        $date = (new ContentDateParser())->parse('2026-09-14');

        $this->assertSame('2026-09-14', $date?->setTimezone(new \DateTimeZone($timeZone))->format('Y-m-d'));
    }

    public static function timeZonesDataProvider(): \Generator
    {
        yield 'UTC' => ['timeZone' => 'UTC'];
        yield 'Europe/Berlin' => ['timeZone' => 'Europe/Berlin'];
        yield 'Europe/London' => ['timeZone' => 'Europe/London'];
        yield 'America/Los_Angeles' => ['timeZone' => 'America/Los_Angeles'];
        yield 'Asia/Tokyo' => ['timeZone' => 'Asia/Tokyo'];
    }

    #[Test]
    public function datetimeColumnKeepsItsTime(): void
    {
        $date = (new ContentDateParser())->parse('2026-09-14 18:30:00');

        $this->assertSame('2026-09-14 18:30:00', $date?->format('Y-m-d H:i:s'));
    }

    #[Test]
    #[DataProvider('noDatesDataProvider')]
    public function valueWithoutDateGivesNull(mixed $value): void
    {
        $this->assertNull((new ContentDateParser())->parse($value));
    }

    public static function noDatesDataProvider(): \Generator
    {
        yield 'zero timestamp' => [
            'value' => 0,
        ];
        yield 'zero timestamp as string' => [
            'value' => '0',
        ];
        yield 'SQL NULL' => [
            'value' => null,
        ];
        yield 'empty string' => [
            'value' => '',
        ];
        yield 'zero date' => [
            'value' => '0000-00-00',
        ];
        yield 'zero datetime' => [
            'value' => '0000-00-00 00:00:00',
        ];
        yield 'text' => [
            'value' => 'soon',
        ];
        yield 'list' => [
            'value' => ['2026-09-14'],
        ];
    }
}
