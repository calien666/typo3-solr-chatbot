<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * Text of one chatbot chunk, before it becomes a Solr document.
 */
final readonly class Chunk
{
    /**
     * @param string $anchor The id of the content element the chunk starts in
     * @param list<string> $headingPath
     */
    public function __construct(
        public string $anchor,
        public array $headingPath,
        public string $text,
    ) {}
}
