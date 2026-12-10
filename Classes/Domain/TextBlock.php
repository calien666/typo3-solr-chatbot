<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * A heading or a paragraph-like piece of text of a content element, whitespace collapsed.
 */
final readonly class TextBlock
{
    public function __construct(
        public string $text,
        public bool $isHeading = false,
    ) {}
}
