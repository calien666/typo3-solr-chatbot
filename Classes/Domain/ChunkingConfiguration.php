<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * How the pages of one site are split into chunks. Build it with ChunkingConfigurationFactory from the site
 * settings. Lengths are in characters.
 */
final readonly class ChunkingConfiguration
{
    public function __construct(
        public bool $enabled,
        public string $elementIdPattern,
        public int $minimumLength,
        public int $maximumLength,
        public int $overlap,
    ) {}
}
