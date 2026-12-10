<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * How the pages of one site are split into chunks. Build it with ChunkingConfigurationFactory from the site
 * settings. An element is a content element when the value of `elementAttribute` (each class name for `class`)
 * matches `elementPattern`. Lengths are in characters.
 */
final readonly class ChunkingConfiguration
{
    public function __construct(
        public bool $enabled,
        public ContentElementDetection $detection,
        public string $elementAttribute,
        public string $elementPattern,
        public bool $headingFallback,
        public int $minimumLength,
        public int $maximumLength,
        public int $overlap,
    ) {}
}
