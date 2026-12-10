<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * A page document as EXT:solr indexed it: one per language and combination of frontend user groups.
 */
final readonly class IndexedPageDocument
{
    /**
     * @param list<string> $access The values of EXT:solr's multi-valued `access` field, such as `r:0` and `c:0,1`
     */
    public function __construct(
        public string $id,
        public array $access,
        public string $url,
    ) {}
}
