<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

use ApacheSolrForTypo3\Solr\System\Solr\Document\Document;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * What a chunk source gets to read the text of one document EXT:solr is indexing: the page or the record behind the
 * document, the language and the frontend user groups of the document variant, and the processed document itself.
 */
final readonly class ChunkSourceContext
{
    /**
     * @param string $table The table of the index queue item, `pages` for a page
     * @param int $uid The uid of the page or record in the default language
     * @param Document $document The page or record document, after EXT:solr's field processing
     * @param list<int> $userGroups For a page, the frontend user groups of the page document variant; for a record,
     *                             the groups of its access, any one of which admits a visitor
     * @param RecordChunkMapping|null $mapping The record mapping, null for pages
     * @param string|null $renderedHtml The HTML rendered for the page document, null for records
     */
    public function __construct(
        public Site $site,
        public SiteLanguage $language,
        public string $table,
        public int $uid,
        public Document $document,
        public ChunkingConfiguration $chunking,
        public array $userGroups,
        public ?RecordChunkMapping $mapping = null,
        public ?string $renderedHtml = null,
    ) {}
}
