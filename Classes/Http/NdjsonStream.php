<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Http;

use Calien\SolrChatbot\Exception\StreamNotWritableException;
use Psr\Http\Message\StreamInterface;
use TYPO3\CMS\Core\Http\SelfEmittableStreamInterface;
use TYPO3\CMS\Core\Http\Stream;

/**
 * Response body that sends NDJSON lines to the client while they are produced. TYPO3 calls emit() when it sends the
 * response; every other method reads all lines into a buffer first, which is what functional tests and middlewares
 * reading the body see.
 */
final class NdjsonStream implements SelfEmittableStreamInterface
{
    private ?StreamInterface $buffer = null;

    /**
     * @param iterable<string> $lines Each line ends with "\n"
     */
    public function __construct(
        private readonly iterable $lines,
    ) {}

    public function emit(): void
    {
        if ($this->buffer !== null) {
            echo (string)$this->buffer;
            return;
        }
        foreach ($this->lines as $line) {
            echo $line;
            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();
        }
    }

    public function __toString(): string
    {
        return (string)$this->buffer();
    }

    public function close(): void
    {
        $this->buffer()->close();
    }

    public function detach()
    {
        return $this->buffer()->detach();
    }

    public function getSize(): ?int
    {
        return $this->buffer()->getSize();
    }

    public function tell(): int
    {
        return $this->buffer()->tell();
    }

    public function eof(): bool
    {
        return $this->buffer()->eof();
    }

    public function isSeekable(): bool
    {
        return $this->buffer()->isSeekable();
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        $this->buffer()->seek($offset, $whence);
    }

    public function rewind(): void
    {
        $this->buffer()->rewind();
    }

    public function isWritable(): bool
    {
        return false;
    }

    public function write(string $string): int
    {
        throw new StreamNotWritableException('An NDJSON response stream is not writable.', 1796949118);
    }

    public function isReadable(): bool
    {
        return true;
    }

    public function read(int $length): string
    {
        return $this->buffer()->read($length);
    }

    public function getContents(): string
    {
        return $this->buffer()->getContents();
    }

    public function getMetadata(?string $key = null)
    {
        return $this->buffer()->getMetadata($key);
    }

    private function buffer(): StreamInterface
    {
        if ($this->buffer === null) {
            $this->buffer = new Stream('php://temp', 'rw+');
            foreach ($this->lines as $line) {
                $this->buffer->write($line);
            }
            $this->buffer->rewind();
        }
        return $this->buffer;
    }
}
