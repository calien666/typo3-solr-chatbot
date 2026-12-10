<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Indexing;

use Calien\SolrChatbot\Domain\ContentElementText;
use Calien\SolrChatbot\Domain\TextBlock;
use Masterminds\HTML5;

/**
 * Reads the text of the content elements of a rendered page, the way a browser parses the HTML. Only the parts
 * between the TYPO3SEARCH_begin and TYPO3SEARCH_end markers count, or the whole page if it has no markers. A
 * content element is every element whose id matches the given pattern; elements containing other content
 * elements are containers, whose heading becomes part of the heading path of their children.
 */
final class ChunkExtractor
{
    private const HEADINGS = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'];
    private const BLOCKS = ['p', 'li', 'dt', 'dd', 'blockquote', 'pre', 'td', 'th', 'caption', 'figcaption', 'address'];
    private const IGNORED = ['script', 'style', 'noscript', 'template', 'svg', 'head'];

    /**
     * @return list<ContentElementText>
     */
    public function extract(string $html, string $elementIdPattern): array
    {
        $document = (new HTML5(['disable_html_ns' => true]))->loadHTML($this->searchableHtml($html));
        $elements = [];
        foreach ($document->getElementsByTagName('*') as $element) {
            if (preg_match($elementIdPattern, $element->getAttribute('id')) === 1) {
                $elements[] = $element;
            }
        }
        $texts = [];
        foreach ($elements as $element) {
            $blocks = [];
            $buffer = '';
            $this->collect($element, $elementIdPattern, $blocks, $buffer);
            $this->flush($blocks, $buffer);
            if ($blocks === [] || ($this->isContainer($element, $elementIdPattern) && count($blocks) === 1 && $blocks[0]->isHeading)) {
                continue;
            }
            $texts[] = new ContentElementText(
                $element->getAttribute('id'),
                $this->headingPath($element, $elementIdPattern, $blocks),
                $blocks,
            );
        }
        return $texts;
    }

    private function searchableHtml(string $html): string
    {
        if (preg_match_all('/<!--\s*TYPO3SEARCH_begin\s*-->(.*?)<!--\s*TYPO3SEARCH_end\s*-->/s', $html, $matches) < 1) {
            return $html;
        }
        return '<!DOCTYPE html><html><body>' . implode("\n", $matches[1]) . '</body></html>';
    }

    /**
     * Walks the element without descending into nested content elements, turning headings and block elements
     * into text blocks and collecting loose text in the buffer.
     *
     * @param list<TextBlock> $blocks
     */
    private function collect(\DOMNode $node, string $elementIdPattern, array &$blocks, string &$buffer): void
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $buffer .= $child->data;
                continue;
            }
            if (!$child instanceof \DOMElement || in_array($child->tagName, self::IGNORED, true)) {
                continue;
            }
            if (preg_match($elementIdPattern, $child->getAttribute('id')) === 1) {
                $this->flush($blocks, $buffer);
                $buffer = '';
                continue;
            }
            $isHeading = in_array($child->tagName, self::HEADINGS, true);
            if ($isHeading || in_array($child->tagName, self::BLOCKS, true)) {
                $this->flush($blocks, $buffer);
                $buffer = '';
                $this->flush($blocks, $this->textOf($child), $isHeading);
                continue;
            }
            $this->collect($child, $elementIdPattern, $blocks, $buffer);
            if ($child->tagName === 'br' || $child->tagName === 'div') {
                $this->flush($blocks, $buffer);
                $buffer = '';
            }
        }
    }

    /**
     * @param list<TextBlock> $blocks
     */
    private function flush(array &$blocks, string $text, bool $isHeading = false): void
    {
        $normalized = trim((string)preg_replace('/\s+/u', ' ', $text));
        if ($normalized !== '') {
            $blocks[] = new TextBlock($normalized, $isHeading);
        }
    }

    private function textOf(\DOMElement $element): string
    {
        $text = '';
        foreach ($element->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $text .= $child->data;
            } elseif ($child instanceof \DOMElement && !in_array($child->tagName, self::IGNORED, true)) {
                $text .= ' ' . $this->textOf($child) . ' ';
            }
        }
        return $text;
    }

    private function isContainer(\DOMElement $element, string $elementIdPattern): bool
    {
        foreach ($element->getElementsByTagName('*') as $descendant) {
            if (preg_match($elementIdPattern, $descendant->getAttribute('id')) === 1) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param list<TextBlock> $blocks
     * @return list<string>
     */
    private function headingPath(\DOMElement $element, string $elementIdPattern, array $blocks): array
    {
        $path = [];
        for ($ancestor = $element->parentNode; $ancestor instanceof \DOMElement; $ancestor = $ancestor->parentNode) {
            if (preg_match($elementIdPattern, $ancestor->getAttribute('id')) === 1) {
                $heading = $this->ownHeading($ancestor, $elementIdPattern);
                if ($heading !== null) {
                    array_unshift($path, $heading);
                }
            }
        }
        if (($blocks[0] ?? null)?->isHeading === true) {
            $path[] = $blocks[0]->text;
        }
        return $path;
    }

    private function ownHeading(\DOMElement $container, string $elementIdPattern): ?string
    {
        $blocks = [];
        $buffer = '';
        $this->collect($container, $elementIdPattern, $blocks, $buffer);
        foreach ($blocks as $block) {
            if ($block->isHeading) {
                return $block->text;
            }
        }
        return null;
    }
}
