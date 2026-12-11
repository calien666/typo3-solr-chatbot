<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * How the pages of one site are split into chunks. Build it with ChunkingConfigurationFactory from the site
 * settings. An element is a content element when the value of `elementAttribute` (each class name for `class`)
 * matches `elementPattern`. Lengths are in characters.
 *
 * `pageSource` is the identifier of the chunk source of pages. The content elements source reads the columns in
 * `colPos` (all when empty) and, per CType in `typeFields`, further fields of the element.
 */
final readonly class ChunkingConfiguration
{
    /**
     * @param list<int> $colPos
     * @param array<string, list<string>> $typeFields Field names by CType
     */
    public function __construct(
        public bool $enabled,
        public ContentElementDetection $detection,
        public string $elementAttribute,
        public string $elementPattern,
        public bool $headingFallback,
        public int $minimumLength,
        public int $maximumLength,
        public int $overlap,
        public string $pageSource = 'renderedHtml',
        public array $colPos = [],
        public array $typeFields = [],
    ) {}
}
