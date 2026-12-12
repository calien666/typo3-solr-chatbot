<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Indexing;

/**
 * Turns the value of a date column into a date: a Unix timestamp of an integer column, the value of a `datetime` column,
 * read in the default time zone, or the day of a `date` column, at noon UTC so it stays the same day in the time zones
 * from UTC-11 to UTC+11 the prompt may show it in. 0, empty values, zero dates and other text give null.
 */
final class ContentDateParser
{
    public function parse(mixed $value): ?\DateTimeImmutable
    {
        if (is_int($value) || (is_string($value) && preg_match('/^-?[0-9]+$/', $value) === 1)) {
            return (int)$value === 0 ? null : new \DateTimeImmutable('@' . (int)$value);
        }
        if (!is_string($value) || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}( [0-9]{2}:[0-9]{2}:[0-9]{2})?$/', $value) !== 1 || str_starts_with($value, '0000-00-00')) {
            return null;
        }
        if (strlen($value) === 10) {
            $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
            return $day === false ? null : $day->setTime(12, 0);
        }
        $date = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value);
        return $date === false ? null : $date;
    }
}
