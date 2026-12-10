<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * A source of an answer as shown to the visitor. The id is the number the answer cites as [id].
 */
final readonly class Source
{
    public function __construct(
        public int $id,
        public string $title,
        public string $url,
    ) {}
}
