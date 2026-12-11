<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Indexing;

/**
 * Turns the value of a date column into a date: a Unix timestamp of an integer column, or the value of a `date` or
 * `datetime` column, read in the default time zone. 0, empty values, zero dates and other text give null.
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
        $date = \DateTimeImmutable::createFromFormat(strlen($value) === 10 ? '!Y-m-d' : 'Y-m-d H:i:s', $value);
        return $date === false ? null : $date;
    }
}
