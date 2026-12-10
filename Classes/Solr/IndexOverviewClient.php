<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Solr;

use Calien\SolrChatbot\Domain\ChunkCounts;
use Calien\SolrChatbot\Domain\IndexedChunk;
use Calien\SolrChatbot\Domain\IndexedChunkList;
use Calien\SolrChatbot\Domain\IndexedPage;
use Calien\SolrChatbot\Domain\IndexedPageDocument;
use Calien\SolrChatbot\Domain\IndexedPageList;
use Calien\SolrChatbot\Domain\SolrCore;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;

/**
 * Reads page documents and chunks for the backend overview. Every query is bounded; lists are paginated and pages
 * are counted from 1.
 */
#[Autoconfigure(public: true)]
final readonly class IndexOverviewClient
{
    private const PAGE_DOCUMENT_LIMIT = 20;
    private const CHUNK_PAGE_SIZE = 50;
    private const PAGE_LIST_SIZE = 20;
    private const WITHOUT_CHUNKS_FILTER = '-_query_:"{!join from=chunkPageDocument_stringS to=id}isChatbotChunk_boolS:true"';

    public function __construct(
        private SolrSelectClient $client,
    ) {}

    /**
     * @return list<IndexedPageDocument>
     */
    public function pageDocuments(SolrCore $core, string $siteHash, int $pageUid): array
    {
        $response = $this->client->select($core, [
            ['q', '*:*'],
            ...$this->pageFilters($siteHash),
            ['fq', sprintf('uid:%d', $pageUid)],
            ['fl', 'id,access,url'],
            ['sort', 'id asc'],
            ['rows', (string)self::PAGE_DOCUMENT_LIMIT],
        ]);
        $documents = [];
        foreach ($this->docs($response) as $doc) {
            $documents[] = new IndexedPageDocument($this->string($doc, 'id'), $this->strings($doc, 'access'), $this->string($doc, 'url'));
        }
        return $documents;
    }

    public function chunks(SolrCore $core, string $pageDocumentId, int $page): IndexedChunkList
    {
        $page = max(1, $page);
        $response = $this->client->select($core, [
            ['q', '*:*'],
            ['fq', 'isChatbotChunk_boolS:true'],
            ['fq', sprintf('chunkPageDocument_stringS:"%s"', addcslashes($pageDocumentId, '"\\'))],
            ['fl', 'id,chunkAnchor_stringS,title,url,content'],
            ['sort', 'id asc'],
            ['start', (string)(($page - 1) * self::CHUNK_PAGE_SIZE)],
            ['rows', (string)self::CHUNK_PAGE_SIZE],
        ]);
        $chunks = [];
        foreach ($this->docs($response) as $doc) {
            $chunks[] = new IndexedChunk(
                $this->string($doc, 'id'),
                $this->string($doc, 'chunkAnchor_stringS'),
                $this->string($doc, 'title'),
                $this->string($doc, 'url'),
                mb_strlen($this->string($doc, 'content')),
            );
        }
        return new IndexedChunkList((int)($response['numFound'] ?? 0), $page, self::CHUNK_PAGE_SIZE, $chunks);
    }

    public function pagesWithoutChunks(SolrCore $core, string $siteHash, int $page): IndexedPageList
    {
        $page = max(1, $page);
        $response = $this->client->select($core, [
            ['q', '*:*'],
            ...$this->pageFilters($siteHash),
            ['fq', self::WITHOUT_CHUNKS_FILTER],
            ['fl', 'uid,title,url'],
            ['sort', 'uid asc'],
            ['start', (string)(($page - 1) * self::PAGE_LIST_SIZE)],
            ['rows', (string)self::PAGE_LIST_SIZE],
        ]);
        $pages = [];
        foreach ($this->docs($response) as $doc) {
            $pages[] = new IndexedPage((int)($doc['uid'] ?? 0), $this->string($doc, 'title'), $this->string($doc, 'url'));
        }
        return new IndexedPageList((int)($response['numFound'] ?? 0), $page, self::PAGE_LIST_SIZE, $pages);
    }

    public function counts(SolrCore $core, string $siteHash): ChunkCounts
    {
        $pages = $this->client->select($core, [['q', '*:*'], ...$this->pageFilters($siteHash), ['rows', '0']]);
        $chunks = $this->client->select($core, [
            ['q', '*:*'],
            ['fq', 'isChatbotChunk_boolS:true'],
            ['fq', $this->siteHashFilter($siteHash)],
            ['rows', '0'],
        ]);
        $withoutChunks = $this->client->select($core, [
            ['q', '*:*'],
            ...$this->pageFilters($siteHash),
            ['fq', self::WITHOUT_CHUNKS_FILTER],
            ['rows', '0'],
        ]);
        return new ChunkCounts($core->name, (int)($pages['numFound'] ?? 0), (int)($chunks['numFound'] ?? 0), (int)($withoutChunks['numFound'] ?? 0));
    }

    private function siteHashFilter(string $siteHash): string
    {
        return sprintf('siteHash:"%s"', addcslashes($siteHash, '"\\'));
    }

    /**
     * @return list<array{string, string}>
     */
    private function pageFilters(string $siteHash): array
    {
        return [
            ['fq', 'type:pages'],
            ['fq', $this->siteHashFilter($siteHash)],
            ['fq', '-isChatbotChunk_boolS:true'],
        ];
    }

    /**
     * @param array<mixed> $response
     * @return list<array<mixed>>
     */
    private function docs(array $response): array
    {
        $docs = [];
        foreach (is_array($response['docs'] ?? null) ? $response['docs'] : [] as $doc) {
            if (is_array($doc)) {
                $docs[] = $doc;
            }
        }
        return $docs;
    }

    /**
     * Reads a multi-valued field, which Solr returns as an array; a single value becomes a list of one.
     *
     * @param array<mixed> $doc
     * @return list<string>
     */
    private function strings(array $doc, string $field): array
    {
        $values = $doc[$field] ?? [];
        $strings = [];
        foreach (is_array($values) ? $values : [$values] as $value) {
            if (is_scalar($value)) {
                $strings[] = (string)$value;
            }
        }
        return $strings;
    }

    /**
     * @param array<mixed> $doc
     */
    private function string(array $doc, string $field): string
    {
        $value = $doc[$field] ?? '';
        return is_scalar($value) ? (string)$value : '';
    }
}
