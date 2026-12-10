<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * What the backend overview shows: the page, the language, and the page numbers of the chunk list of one page
 * document and of the list of pages without chunks. Pages are counted from 1.
 */
final readonly class OverviewSelection
{
    public function __construct(
        public int $pageUid,
        public int $languageId,
        public string $documentId,
        public int $chunkPage,
        public int $listPage,
    ) {}
}
