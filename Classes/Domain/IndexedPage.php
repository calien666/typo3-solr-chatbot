<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * A page as listed in the backend overview, for example among the pages without chunks.
 */
final readonly class IndexedPage
{
    public function __construct(
        public int $uid,
        public string $title,
        public string $url,
    ) {}
}
