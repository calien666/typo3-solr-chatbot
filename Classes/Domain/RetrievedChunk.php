<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * A chunk document as returned by a retrieval query.
 */
final readonly class RetrievedChunk
{
    /**
     * @param string $type The record type of the chunk, `pages` or the table of a record
     * @param \DateTimeImmutable|null $date The date of the content, null when the chunk has none
     */
    public function __construct(
        public string $id,
        public int $pageUid,
        public string $anchor,
        public string $title,
        public string $pageTitle,
        public string $url,
        public string $content,
        public string $type = '',
        public ?\DateTimeImmutable $date = null,
    ) {}
}
