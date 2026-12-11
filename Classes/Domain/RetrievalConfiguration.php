<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * Retrieval settings of one site. Build it with RetrievalConfigurationFactory from the site settings.
 */
final readonly class RetrievalConfiguration
{
    /**
     * @param string $queryFields The edismax `qf` of the lexical query: field names with optional `^weight`
     * @param string $minimumMatch The edismax `mm` of the lexical query, empty for Solr's default
     * @param array<string, float> $typeBoosts Score factor per record type (`type` field of the chunk)
     * @param float $recencyWeight 0 to 1, how much newer chunks are preferred; 0 switches the recency boost off
     * @param int $recencyHalfLife Age in days at which the recency factor is halved
     */
    public function __construct(
        public int $resultCount,
        public float $minimumScore,
        public int $rankConstant,
        public int $vectorTopK,
        public string $queryFields = 'title content',
        public string $minimumMatch = '',
        public array $typeBoosts = [],
        public float $recencyWeight = 0.0,
        public int $recencyHalfLife = 365,
    ) {}
}
