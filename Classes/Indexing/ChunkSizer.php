<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Indexing;

use Calien\SolrChatbot\Domain\Chunk;
use Calien\SolrChatbot\Domain\ChunkingConfiguration;
use Calien\SolrChatbot\Domain\ContentElementText;
use Calien\SolrChatbot\Domain\TextBlock;

/**
 * Turns the content elements of a page into chunks within the configured lengths. A content element shorter
 * than the minimum is appended to the preceding chunk; a longer one than the maximum is split at its headings,
 * then between blocks, then between words. Parts split between blocks or words start with the end of the
 * previous part, at most the configured overlap.
 */
final class ChunkSizer
{
    /**
     * @param list<ContentElementText> $elements
     * @return list<Chunk>
     */
    public function size(array $elements, ChunkingConfiguration $configuration): array
    {
        $chunks = [];
        foreach ($elements as $element) {
            $parts = $this->split($element, $configuration);
            $previous = $chunks[array_key_last($chunks) ?? 0] ?? null;
            if ($previous !== null && count($parts) === 1 && $this->isShortEnoughToAppend($previous, $parts[0], $configuration)) {
                $chunks[array_key_last($chunks)] = new Chunk($previous->anchor, $previous->headingPath, $previous->text . "\n" . $parts[0]->text);
                continue;
            }
            array_push($chunks, ...$parts);
        }
        return $chunks;
    }

    private function isShortEnoughToAppend(Chunk $previous, Chunk $part, ChunkingConfiguration $configuration): bool
    {
        return mb_strlen($part->text) < $configuration->minimumLength
            && mb_strlen($previous->text) + 1 + mb_strlen($part->text) <= $configuration->maximumLength;
    }

    /**
     * @return list<Chunk>
     */
    private function split(ContentElementText $element, ChunkingConfiguration $configuration): array
    {
        $text = $this->join($element->blocks);
        if (mb_strlen($text) <= $configuration->maximumLength) {
            return [new Chunk($element->anchor, $element->headingPath, $text)];
        }
        $chunks = [];
        foreach ($this->sections($element->blocks) as $index => $section) {
            $headingPath = $element->headingPath;
            if ($index > 0) {
                $headingPath[] = $section[0]->text;
            }
            foreach ($this->splitSection($section, $configuration) as $part) {
                $chunks[] = new Chunk($element->anchor, $headingPath, $part);
            }
        }
        return $chunks;
    }

    /**
     * Groups the blocks into sections, each but the first starting with a heading.
     *
     * @param list<TextBlock> $blocks
     * @return list<non-empty-list<TextBlock>>
     */
    private function sections(array $blocks): array
    {
        $sections = [];
        $current = [];
        foreach ($blocks as $index => $block) {
            if ($block->isHeading && $index > 0 && $current !== []) {
                $sections[] = $current;
                $current = [];
            }
            $current[] = $block;
        }
        if ($current !== []) {
            $sections[] = $current;
        }
        return $sections;
    }

    /**
     * @param list<TextBlock> $section
     * @return list<string>
     */
    private function splitSection(array $section, ChunkingConfiguration $configuration): array
    {
        $text = $this->join($section);
        if (mb_strlen($text) <= $configuration->maximumLength) {
            return [$text];
        }
        $limit = $configuration->maximumLength - $configuration->overlap - 1;
        $parts = [];
        $previous = null;
        foreach ($this->pack($section, $limit) as [$part, $continuesBlock]) {
            $overlap = $previous === null ? '' : $this->tail($previous, $configuration->overlap);
            $parts[] = $overlap === '' ? $part : $overlap . ($continuesBlock ? ' ' : "\n") . $part;
            $previous = $part;
        }
        return $parts;
    }

    /**
     * Packs blocks into parts of at most $limit characters, splitting blocks that are longer between words.
     *
     * @param list<TextBlock> $blocks
     * @return list<array{string, bool}> Text of each part, and whether it continues a block of the previous part
     */
    private function pack(array $blocks, int $limit): array
    {
        $parts = [];
        $current = null;
        foreach ($blocks as $block) {
            foreach ($this->pieces($block->text, $limit) as $pieceIndex => $piece) {
                if ($current !== null && $pieceIndex === 0 && mb_strlen($current[0]) + 1 + mb_strlen($piece) <= $limit) {
                    $current[0] .= "\n" . $piece;
                    continue;
                }
                if ($current !== null) {
                    $parts[] = $current;
                }
                $current = [$piece, $pieceIndex > 0];
            }
        }
        if ($current !== null) {
            $parts[] = $current;
        }
        return $parts;
    }

    /**
     * @return list<string> The text in pieces of at most $limit characters, cut between words where possible
     */
    private function pieces(string $text, int $limit): array
    {
        $pieces = [];
        $current = '';
        foreach (explode(' ', $text) as $word) {
            while (mb_strlen($word) > $limit) {
                if ($current !== '') {
                    $pieces[] = $current;
                    $current = '';
                }
                $pieces[] = mb_substr($word, 0, $limit);
                $word = mb_substr($word, $limit);
            }
            $candidate = $current === '' ? $word : $current . ' ' . $word;
            if (mb_strlen($candidate) <= $limit) {
                $current = $candidate;
                continue;
            }
            $pieces[] = $current;
            $current = $word;
        }
        if ($current !== '') {
            $pieces[] = $current;
        }
        return $pieces;
    }

    /**
     * @return string At most $length characters from the end of the text, starting at a word
     */
    private function tail(string $text, int $length): string
    {
        if ($length === 0) {
            return '';
        }
        if (mb_strlen($text) <= $length) {
            return $text;
        }
        $tail = mb_substr($text, -$length);
        if (!in_array(mb_substr($text, -$length - 1, 1), [' ', "\n"], true)) {
            $space = mb_strpos($tail, ' ');
            $tail = $space === false ? '' : mb_substr($tail, $space + 1);
        }
        return trim($tail);
    }

    /**
     * @param list<TextBlock> $blocks
     */
    private function join(array $blocks): string
    {
        return implode("\n", array_map(static fn(TextBlock $block): string => $block->text, $blocks));
    }
}
