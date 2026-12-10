<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * The text of one rendered content element, in document order.
 */
final readonly class ContentElementText
{
    /**
     * @param string $anchor The id attribute of the element, used as URL fragment
     * @param list<string> $headingPath Headings of the enclosing containers, then the element's own heading
     * @param list<TextBlock> $blocks
     */
    public function __construct(
        public string $anchor,
        public array $headingPath,
        public array $blocks,
    ) {}

    public function length(): int
    {
        $length = 0;
        foreach ($this->blocks as $block) {
            $length += mb_strlen($block->text);
        }
        return $length;
    }
}
