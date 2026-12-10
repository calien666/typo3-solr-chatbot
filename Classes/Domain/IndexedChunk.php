<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * A chunk document as shown in the backend overview.
 */
final readonly class IndexedChunk
{
    public function __construct(
        public string $id,
        public string $anchor,
        public string $title,
        public string $url,
        public int $length,
    ) {}
}
