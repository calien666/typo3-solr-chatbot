<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * How the documents of one index queue configuration get chunks, read from
 * `plugin.tx_solr.index.queue.<name>.chatbot`.
 */
final readonly class RecordChunkMapping
{
    /**
     * @param string $source Identifier of the chunk source
     * @param string $table The table of the index queue configuration
     * @param list<string> $fields Record columns to read, the first one is the heading
     * @param string $contentElementRelation Column relating the record to its content elements, empty for none
     * @param list<string> $metadata Fields of the record document every chunk copies
     * @param string $dateField Record column holding the date of the content, empty for none
     */
    public function __construct(
        public string $source,
        public string $table,
        public array $fields = [],
        public string $contentElementRelation = '',
        public array $metadata = [],
        public string $dateField = '',
    ) {}
}
