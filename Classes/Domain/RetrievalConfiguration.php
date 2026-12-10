<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * Retrieval settings of one site. Build it with RetrievalConfigurationFactory from the site settings.
 */
final readonly class RetrievalConfiguration
{
    public function __construct(
        public int $resultCount,
        public float $minimumScore,
        public int $rankConstant,
        public int $vectorTopK,
    ) {}
}
