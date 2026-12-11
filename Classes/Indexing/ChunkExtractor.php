<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Indexing;

use Calien\SolrChatbot\Domain\ChunkingConfiguration;
use Calien\SolrChatbot\Domain\ContentElementDetection;
use Calien\SolrChatbot\Domain\ContentElementText;
use Calien\SolrChatbot\Domain\TextBlock;
use Masterminds\HTML5;

/**
 * Reads the text of the content elements of a rendered page, the way a browser parses the HTML. Only the parts
 * between the TYPO3SEARCH_begin and TYPO3SEARCH_end markers count, or the whole page if it has no markers.
 *
 * An element matches when the configured attribute matches the configured pattern. A matching element with content
 * is a wrapper around a content element; an empty one is an anchor whose content element runs over its following
 * siblings up to the next sibling that is or contains a content element. Anchors at the start of a wrapper, like the
 * anchor of a translated element, belong to that wrapper, and anchors directly after an anchor belong to it. Wrappers
 * containing other content elements are containers, whose heading becomes part of the heading path of their children.
 */
final class ChunkExtractor
{
    private const HEADINGS = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'];
    private const BLOCKS = ['p', 'li', 'dt', 'dd', 'blockquote', 'pre', 'td', 'th', 'caption', 'figcaption', 'address'];
    private const IGNORED = ['script', 'style', 'noscript', 'template', 'svg', 'head'];
    private const WRAPPER = 'wrapper';
    private const ANCHOR = 'anchor';

    /**
     * @return list<ContentElementText>
     */
    public function extract(string $html, ChunkingConfiguration $configuration): array
    {
        $document = (new HTML5(['disable_html_ns' => true]))->loadHTML($this->searchableHtml($html));
        $all = [];
        foreach ($document->getElementsByTagName('*') as $element) {
            $all[] = $element;
        }
        $boundaries = $this->boundaries($all, $configuration);
        $texts = [];
        foreach ($all as $position => $element) {
            if (!isset($boundaries[$element])) {
                continue;
            }
            $text = $this->text($element, $boundaries, $configuration, array_slice($all, 0, $position));
            if ($text !== null) {
                $texts[] = $text;
            }
        }
        if ($texts === [] && $configuration->headingFallback) {
            return $this->sections($document, $all, $configuration);
        }
        return $texts;
    }

    /**
     * Reads the text blocks of an HTML fragment, such as the bodytext of a content element, with the same rules as
     * the content elements of a page: headings and block elements become blocks of their own, loose text in between
     * becomes a block, scripts and styles are ignored. Plain text becomes one block.
     *
     * @return list<TextBlock>
     */
    public function blocks(string $html): array
    {
        $document = (new HTML5(['disable_html_ns' => true]))->loadHTML('<!DOCTYPE html><html><body>' . $html . '</body></html>');
        $body = $document->getElementsByTagName('body')->item(0) ?? $document;
        $blocks = [];
        $buffer = '';
        /** @var \SplObjectStorage<\DOMElement, string> $none */
        $none = new \SplObjectStorage();
        $this->collect($body->childNodes, $none, $blocks, $buffer);
        $this->flush($blocks, $buffer);
        return $blocks;
    }

    /**
     * Splits the searchable part at its headings when no content element is detected. Text before the first heading
     * forms a section of its own.
     *
     * @param list<\DOMElement> $all
     * @return list<ContentElementText>
     */
    private function sections(\DOMDocument $document, array $all, ChunkingConfiguration $configuration): array
    {
        $body = $document->getElementsByTagName('body')->item(0) ?? $document;
        $blocks = [];
        $buffer = '';
        /** @var \SplObjectStorage<\DOMElement, string> $none */
        $none = new \SplObjectStorage();
        $this->collect($body->childNodes, $none, $blocks, $buffer);
        $this->flush($blocks, $buffer);
        $headings = [];
        foreach ($all as $position => $element) {
            if (in_array($element->tagName, self::HEADINGS, true) && trim($this->textOf($element)) !== '') {
                $headings[] = $this->linkAnchor($element, $configuration, array_slice($all, 0, $position));
            }
        }
        $sections = [];
        $current = [];
        $anchor = '';
        $headingIndex = 0;
        foreach ($blocks as $block) {
            if ($block->isHeading) {
                $sections[] = [$anchor, $current];
                $current = [];
                $anchor = $headings[$headingIndex++] ?? $anchor;
            }
            $current[] = $block;
        }
        $sections[] = [$anchor, $current];
        $texts = [];
        foreach ($sections as [$sectionAnchor, $sectionBlocks]) {
            if ($sectionBlocks !== []) {
                $texts[] = new ContentElementText($sectionAnchor, $sectionBlocks[0]->isHeading ? [$sectionBlocks[0]->text] : [], $sectionBlocks);
            }
        }
        return $texts;
    }

    /**
     * @param \SplObjectStorage<\DOMElement, string> $boundaries
     * @param list<\DOMElement> $preceding All elements before the start element, in document order
     */
    private function text(\DOMElement $start, \SplObjectStorage $boundaries, ChunkingConfiguration $configuration, array $preceding): ?ContentElementText
    {
        $blocks = [];
        $buffer = '';
        $continue = $this->collect($start->childNodes, $boundaries, $blocks, $buffer);
        if ($continue && $boundaries[$start] === self::ANCHOR) {
            $this->collect($this->extent($start, $boundaries), $boundaries, $blocks, $buffer);
        }
        $this->flush($blocks, $buffer);
        $isContainer = $boundaries[$start] === self::WRAPPER && $this->containsBoundary($start, $boundaries);
        if ($blocks === [] || ($isContainer && count($blocks) === 1 && $blocks[0]->isHeading)) {
            return null;
        }
        return new ContentElementText(
            $this->linkAnchor($start, $configuration, $preceding),
            $this->headingPath($start, $boundaries, $blocks),
            $blocks,
        );
    }

    /**
     * Finds the elements that start a content element, mapped to WRAPPER or ANCHOR.
     *
     * @param list<\DOMElement> $elements In document order
     * @return \SplObjectStorage<\DOMElement, string>
     */
    private function boundaries(array $elements, ChunkingConfiguration $configuration): \SplObjectStorage
    {
        /** @var \SplObjectStorage<\DOMElement, string> $boundaries */
        $boundaries = new \SplObjectStorage();
        foreach ($elements as $element) {
            if (!$this->matches($element, $configuration)) {
                continue;
            }
            $isEmpty = $this->isEmpty($element);
            if ($configuration->detection === ContentElementDetection::Wrapper && $isEmpty) {
                continue;
            }
            if ($configuration->detection === ContentElementDetection::Anchor || $isEmpty) {
                if (!$this->belongsToPrecedingStart($element, $boundaries)) {
                    $boundaries[$element] = self::ANCHOR;
                }
                continue;
            }
            $boundaries[$element] = self::WRAPPER;
        }
        return $boundaries;
    }

    private function matches(\DOMElement $element, ChunkingConfiguration $configuration): bool
    {
        $value = $element->getAttribute($configuration->elementAttribute);
        if ($value === '') {
            return false;
        }
        $candidates = $configuration->elementAttribute === 'class' ? (preg_split('/\s+/', trim($value)) ?: []) : [$value];
        foreach ($candidates as $candidate) {
            if (preg_match($configuration->elementPattern, $candidate) === 1) {
                return true;
            }
        }
        return false;
    }

    private function isEmpty(\DOMElement $element): bool
    {
        foreach ($element->childNodes as $child) {
            if ($child instanceof \DOMElement || ($child instanceof \DOMText && trim($child->data) !== '')) {
                return false;
            }
        }
        return true;
    }

    /**
     * An anchor belongs to a preceding start when only whitespace and empty elements stand before it in its parent,
     * and either one of them is an anchor or the parent is a wrapper.
     *
     * @param \SplObjectStorage<\DOMElement, string> $boundaries
     */
    private function belongsToPrecedingStart(\DOMElement $anchor, \SplObjectStorage $boundaries): bool
    {
        for ($sibling = $anchor->previousSibling; $sibling !== null; $sibling = $sibling->previousSibling) {
            if ($sibling instanceof \DOMText && trim($sibling->data) === '') {
                continue;
            }
            if (!$sibling instanceof \DOMElement || !$this->isEmpty($sibling)) {
                return false;
            }
            if (isset($boundaries[$sibling]) && $boundaries[$sibling] === self::ANCHOR) {
                return true;
            }
        }
        $parent = $anchor->parentNode;
        return $parent instanceof \DOMElement && isset($boundaries[$parent]) && $boundaries[$parent] === self::WRAPPER;
    }

    /**
     * @param \SplObjectStorage<\DOMElement, string> $boundaries
     * @return list<\DOMNode> The siblings after the anchor up to the next sibling that is or contains a content element
     */
    private function extent(\DOMElement $anchor, \SplObjectStorage $boundaries): array
    {
        $nodes = [];
        for ($sibling = $anchor->nextSibling; $sibling !== null; $sibling = $sibling->nextSibling) {
            if ($sibling instanceof \DOMElement && (isset($boundaries[$sibling]) || $this->containsBoundary($sibling, $boundaries))) {
                break;
            }
            $nodes[] = $sibling;
        }
        return $nodes;
    }

    /**
     * @param \SplObjectStorage<\DOMElement, string> $boundaries
     */
    private function containsBoundary(\DOMElement $element, \SplObjectStorage $boundaries): bool
    {
        foreach ($element->getElementsByTagName('*') as $descendant) {
            if (isset($boundaries[$descendant])) {
                return true;
            }
        }
        return false;
    }

    private function searchableHtml(string $html): string
    {
        if (preg_match_all('/<!--\s*TYPO3SEARCH_begin\s*-->(.*?)<!--\s*TYPO3SEARCH_end\s*-->/s', $html, $matches) < 1) {
            return $html;
        }
        return '<!DOCTYPE html><html><body>' . implode("\n", $matches[1]) . '</body></html>';
    }

    /**
     * Turns headings and block elements into text blocks and collects loose text in the buffer. A nested wrapper is
     * skipped; a nested anchor ends the collection, because everything after it belongs to that anchor's element.
     *
     * @param iterable<\DOMNode> $nodes
     * @param \SplObjectStorage<\DOMElement, string> $boundaries
     * @param list<TextBlock> $blocks
     * @return bool false when a nested anchor ended the collection
     */
    private function collect(iterable $nodes, \SplObjectStorage $boundaries, array &$blocks, string &$buffer): bool
    {
        foreach ($nodes as $child) {
            if ($child instanceof \DOMText) {
                $buffer .= $child->data;
                continue;
            }
            if (!$child instanceof \DOMElement || in_array($child->tagName, self::IGNORED, true)) {
                continue;
            }
            if (isset($boundaries[$child])) {
                $this->flush($blocks, $buffer);
                $buffer = '';
                if ($boundaries[$child] === self::ANCHOR) {
                    return false;
                }
                continue;
            }
            $isHeading = in_array($child->tagName, self::HEADINGS, true);
            if ($isHeading || in_array($child->tagName, self::BLOCKS, true)) {
                $this->flush($blocks, $buffer);
                $buffer = '';
                $this->flush($blocks, $this->textOf($child), $isHeading);
                continue;
            }
            $continue = $this->collect($child->childNodes, $boundaries, $blocks, $buffer);
            if ($child->tagName === 'br' || $child->tagName === 'div') {
                $this->flush($blocks, $buffer);
                $buffer = '';
            }
            if (!$continue) {
                return false;
            }
        }
        return true;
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

    /**
     * The id of the start element, else of the nearest element before it, each only if it matches the pattern.
     *
     * @param list<\DOMElement> $preceding
     */
    private function linkAnchor(\DOMElement $start, ChunkingConfiguration $configuration, array $preceding): string
    {
        foreach ([$start, ...array_reverse($preceding)] as $element) {
            $id = $element->getAttribute('id');
            if ($id !== '' && preg_match($configuration->elementPattern, $id) === 1) {
                return $id;
            }
        }
        return '';
    }

    /**
     * @param \SplObjectStorage<\DOMElement, string> $boundaries
     * @param list<TextBlock> $blocks
     * @return list<string>
     */
    private function headingPath(\DOMElement $start, \SplObjectStorage $boundaries, array $blocks): array
    {
        $path = [];
        for ($ancestor = $start->parentNode; $ancestor instanceof \DOMElement; $ancestor = $ancestor->parentNode) {
            if (isset($boundaries[$ancestor]) && $boundaries[$ancestor] === self::WRAPPER) {
                $heading = $this->ownHeading($ancestor, $boundaries);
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

    /**
     * @param \SplObjectStorage<\DOMElement, string> $boundaries
     */
    private function ownHeading(\DOMElement $container, \SplObjectStorage $boundaries): ?string
    {
        $blocks = [];
        $buffer = '';
        $this->collect($container->childNodes, $boundaries, $blocks, $buffer);
        foreach ($blocks as $block) {
            if ($block->isHeading) {
                return $block->text;
            }
        }
        return null;
    }
}
