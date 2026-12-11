<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Chat;

use Calien\SolrChatbot\Domain\Source;

/**
 * Encodes the events of a streamed answer as NDJSON lines: `status`, `token`, `sources`, `notice`, `error` and `done`.
 */
final class StreamEventEncoder
{
    private const FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

    /**
     * @param string $code What the endpoint does before the first token: `searching` or `writing`
     */
    public function status(string $code): string
    {
        return $this->line([
            'type' => 'status',
            'code' => $code,
        ]);
    }

    public function token(string $text): string
    {
        return $this->line([
            'type' => 'token',
            'text' => $text,
        ]);
    }

    /**
     * @param list<Source> $sources
     */
    public function sources(array $sources): string
    {
        return $this->line([
            'type' => 'sources',
            'sources' => array_map(static fn(Source $source): array => [
                'id' => $source->id,
                'title' => $source->title,
                'url' => $source->url,
            ], $sources),
        ]);
    }

    public function notice(string $text): string
    {
        return $this->line([
            'type' => 'notice',
            'text' => $text,
        ]);
    }

    public function error(string $code): string
    {
        return $this->line([
            'type' => 'error',
            'code' => $code,
        ]);
    }

    public function done(): string
    {
        return $this->line([
            'type' => 'done',
        ]);
    }

    /**
     * @param array<string, mixed> $event
     */
    private function line(array $event): string
    {
        return json_encode($event, self::FLAGS) . "\n";
    }
}
