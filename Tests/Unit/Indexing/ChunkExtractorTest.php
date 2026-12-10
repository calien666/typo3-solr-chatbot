<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Indexing;

use Calien\SolrChatbot\Domain\ContentElementText;
use Calien\SolrChatbot\Indexing\ChunkExtractor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ChunkExtractorTest extends TestCase
{
    private const FLUID_STYLED_CONTENT = '/^c[0-9]+$/';

    #[Test]
    public function contentElementsInsideTheSearchMarkersAreExtracted(): void
    {
        $elements = (new ChunkExtractor())->extract($this->fixture('FluidStyledContent.html'), self::FLUID_STYLED_CONTENT);

        $this->assertSame(
            [
                [
                    'anchor' => 'c11',
                    'headingPath' => ['Notice period'],
                    'blocks' => [
                        ['heading', 'Notice period'],
                        ['text', 'The notice period of the contract is three months to the end of a quarter.'],
                        ['text', 'Notice must be given in writing.'],
                    ],
                ],
                [
                    'anchor' => 'c12',
                    'headingPath' => ['Documents'],
                    'blocks' => [
                        ['heading', 'Documents'],
                        ['text', 'Contract'],
                        ['text', 'Terms and conditions'],
                    ],
                ],
                [
                    'anchor' => 'c13',
                    'headingPath' => ['Questions?'],
                    'blocks' => [
                        ['heading', 'Questions?'],
                    ],
                ],
            ],
            $this->normalize($elements)
        );
    }

    #[Test]
    public function nestedContentElementsCarryTheHeadingOfTheirContainer(): void
    {
        $elements = (new ChunkExtractor())->extract($this->fixture('Containers.html'), self::FLUID_STYLED_CONTENT);

        $this->assertSame(
            [
                [
                    'anchor' => 'c21',
                    'headingPath' => ['Contracts overview', 'Notice period'],
                    'blocks' => [
                        ['heading', 'Notice period'],
                        ['text', 'Three months to the end of a quarter.'],
                    ],
                ],
                [
                    'anchor' => 'c22',
                    'headingPath' => ['Contracts overview'],
                    'blocks' => [
                        ['text', 'Contracts run for one year.'],
                    ],
                ],
            ],
            $this->normalize($elements)
        );
    }

    #[Test]
    public function brokenMarkupIsExtractedAsABrowserWouldRenderIt(): void
    {
        $elements = (new ChunkExtractor())->extract($this->fixture('BrokenMarkup.html'), self::FLUID_STYLED_CONTENT);

        $this->assertSame(
            [
                [
                    'anchor' => 'c31',
                    'headingPath' => ['Opening hours'],
                    'blocks' => [
                        ['heading', 'Opening hours'],
                        ['text', 'Monday to Friday from 9 to 17'],
                        ['text', 'Closed on public holidays'],
                    ],
                ],
                [
                    'anchor' => 'c32',
                    'headingPath' => [],
                    'blocks' => [
                        ['text', 'Phone & fax: 0123 <456>'],
                    ],
                ],
            ],
            $this->normalize($elements)
        );
    }

    #[Test]
    public function pageWithoutSearchMarkersIsReadCompletely(): void
    {
        $elements = (new ChunkExtractor())->extract($this->fixture('WithoutMarkers.html'), '/^content-[0-9]+$/');

        $this->assertSame(
            [
                [
                    'anchor' => 'content-5',
                    'headingPath' => ['Welcome'],
                    'blocks' => [
                        ['heading', 'Welcome'],
                        ['text', 'A page whose template sets no search markers.'],
                    ],
                ],
            ],
            $this->normalize($elements)
        );
    }

    #[Test]
    public function pageWithoutMatchingElementsYieldsNothing(): void
    {
        $elements = (new ChunkExtractor())->extract($this->fixture('WithoutMarkers.html'), self::FLUID_STYLED_CONTENT);

        $this->assertSame([], $elements);
    }

    private function fixture(string $name): string
    {
        return (string)file_get_contents(__DIR__ . '/Fixtures/' . $name);
    }

    /**
     * @param list<ContentElementText> $elements
     * @return list<array{anchor: string, headingPath: list<string>, blocks: list<array{string, string}>}>
     */
    private function normalize(array $elements): array
    {
        $normalized = [];
        foreach ($elements as $element) {
            $blocks = [];
            foreach ($element->blocks as $block) {
                $blocks[] = [$block->isHeading ? 'heading' : 'text', $block->text];
            }
            $normalized[] = [
                'anchor' => $element->anchor,
                'headingPath' => $element->headingPath,
                'blocks' => $blocks,
            ];
        }
        return $normalized;
    }
}
