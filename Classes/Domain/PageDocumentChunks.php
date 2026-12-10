<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

final readonly class PageDocumentChunks
{
    public function __construct(
        public IndexedPageDocument $document,
        public IndexedChunkList $chunks,
    ) {}
}
