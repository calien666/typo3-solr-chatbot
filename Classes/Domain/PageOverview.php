<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * The page documents of one page in the core of one language, each with one page of its chunks.
 */
final readonly class PageOverview
{
    /**
     * @param list<PageDocumentChunks> $documents
     */
    public function __construct(
        public string $coreName,
        public array $documents,
    ) {}
}
