<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Solr;

use Calien\SolrChatbot\Domain\ChunkCoverage;
use Calien\SolrChatbot\Domain\SolrCore;

/**
 * Counts the indexed page documents of a site in one core and finds those without chunk, returning at most five of
 * them: a chunk points to its page document through chunkPageDocument_stringS, and a join excludes those pages.
 */
final readonly class ChunkCoverageClient
{
    private const SAMPLE_SIZE = 5;

    public function __construct(
        private SolrSelectClient $client,
    ) {}

    public function coverage(SolrCore $core, string $siteHash): ChunkCoverage
    {
        $pageFilters = [
            ['fq', 'type:pages'],
            ['fq', sprintf('siteHash:"%s"', addcslashes($siteHash, '"\\'))],
            ['fq', '-isChatbotChunk_boolS:true'],
        ];
        $pages = $this->client->select($core, [['q', '*:*'], ...$pageFilters, ['rows', '0']]);
        $withoutChunks = $this->client->select($core, [
            ['q', '*:*'],
            ...$pageFilters,
            ['fq', '-_query_:"{!join from=chunkPageDocument_stringS to=id}isChatbotChunk_boolS:true"'],
            ['fl', 'url'],
            ['rows', (string)self::SAMPLE_SIZE],
        ]);
        $urls = [];
        foreach (is_array($withoutChunks['docs'] ?? null) ? $withoutChunks['docs'] : [] as $doc) {
            if (is_array($doc) && is_string($doc['url'] ?? null)) {
                $urls[] = $doc['url'];
            }
        }
        return new ChunkCoverage((int)($pages['numFound'] ?? 0), (int)($withoutChunks['numFound'] ?? 0), $urls);
    }
}
