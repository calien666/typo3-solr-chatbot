<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * A chunk document as returned by a retrieval query.
 */
final readonly class RetrievedChunk
{
    public function __construct(
        public string $id,
        public int $pageUid,
        public string $anchor,
        public string $title,
        public string $pageTitle,
        public string $url,
        public string $content,
    ) {}
}
