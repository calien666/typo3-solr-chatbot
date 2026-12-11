<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Indexing;

use Calien\SolrChatbot\Domain\ChunkingConfiguration;
use Calien\SolrChatbot\Domain\ContentElementDetection;
use Calien\SolrChatbot\Domain\ContentElementText;
use Calien\SolrChatbot\Domain\TextBlock;
use Calien\SolrChatbot\Indexing\ChunkExtractor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ChunkExtractorTest extends TestCase
{
    #[Test]
    public function richTextBecomesTextBlocks(): void
    {
        $blocks = (new ChunkExtractor())->blocks(
            "<h3>Notice period</h3><p>Three months\n to the end of a quarter.</p><ul><li>Signed contract</li><li>Terms</li></ul>Loose text<script>alert(1)</script>"
        );

        $this->assertEquals([
            new TextBlock('Notice period', true),
            new TextBlock('Three months to the end of a quarter.', false),
            new TextBlock('Signed contract', false),
            new TextBlock('Terms', false),
            new TextBlock('Loose text', false),
        ], $blocks);
    }

    #[Test]
    public function plainTextBecomesOneTextBlock(): void
    {
        $this->assertEquals([new TextBlock('First line second line', false)], (new ChunkExtractor())->blocks("First line\nsecond line"));
        $this->assertSame([], (new ChunkExtractor())->blocks(" \n "));
    }

    #[Test]
    public function contentElementsInsideTheSearchMarkersAreExtracted(): void
    {
        $elements = (new ChunkExtractor())->extract($this->fixture('FluidStyledContent.html'), self::configuration());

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
    public function elementsWithFrameNoneAndTranslatedElementsAreExtracted(): void
    {
        $elements = (new ChunkExtractor())->extract($this->fixture('FrameNone.html'), self::configuration());

        $this->assertSame(
            [
                [
                    'anchor' => 'c11',
                    'headingPath' => ['Notice period'],
                    'blocks' => [
                        ['heading', 'Notice period'],
                        ['text', 'The notice period of the contract is three months to the end of a quarter.'],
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
                        ['text', 'Call us from Monday to Friday.'],
                    ],
                ],
            ],
            $this->normalize($elements)
        );
    }

    #[Test]
    public function containerHoldsElementsOfBothFrameVariants(): void
    {
        $elements = (new ChunkExtractor())->extract($this->fixture('ContainerFrameVariants.html'), self::configuration());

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
    public function wrapperDetectionIgnoresAnchors(): void
    {
        $elements = (new ChunkExtractor())->extract($this->fixture('FrameNone.html'), self::configuration(detection: ContentElementDetection::Wrapper));

        $this->assertSame(['c13'], array_map(static fn(ContentElementText $element): string => $element->anchor, $elements));
        $this->assertSame('Call us from Monday to Friday.', $elements[0]->blocks[1]->text);
    }

    #[Test]
    public function anchorDetectionReadsTheSiblingsAfterEveryMatchingElement(): void
    {
        $html = '<body><span id="c1">Intro</span><p>First text.</p><span id="c2"></span><p>Second text.</p></body>';

        $elements = (new ChunkExtractor())->extract($html, self::configuration(detection: ContentElementDetection::Anchor));

        $this->assertSame(
            [
                [
                    'anchor' => 'c1',
                    'headingPath' => [],
                    'blocks' => [
                        ['text', 'Intro'],
                        ['text', 'First text.'],
                    ],
                ],
                [
                    'anchor' => 'c2',
                    'headingPath' => [],
                    'blocks' => [
                        ['text', 'Second text.'],
                    ],
                ],
            ],
            $this->normalize($elements)
        );
    }

    #[Test]
    public function elementsMarkedByADataAttributeLinkOnlyToMatchingIds(): void
    {
        $elements = (new ChunkExtractor())->extract($this->fixture('DataAttributes.html'), self::configuration(detection: ContentElementDetection::Wrapper, elementAttribute: 'data-ce'));

        $this->assertSame(
            [
                [
                    'anchor' => '',
                    'headingPath' => ['Prices'],
                    'blocks' => [
                        ['heading', 'Prices'],
                        ['text', 'A contract costs ten euros a month.'],
                    ],
                ],
                [
                    'anchor' => 'c8',
                    'headingPath' => [],
                    'blocks' => [
                        ['text', 'Discounts apply to members of the club.'],
                    ],
                ],
            ],
            $this->normalize($elements)
        );
    }

    #[Test]
    public function eachClassNameIsMatchedOnItsOwn(): void
    {
        $elements = (new ChunkExtractor())->extract($this->fixture('DataAttributes.html'), self::configuration(detection: ContentElementDetection::Wrapper, elementAttribute: 'class', elementPattern: '/^ce-[0-9]+$/'));

        $this->assertSame(['Prices', 'Discounts apply to members of the club.'], array_map(static fn(ContentElementText $element): string => $element->blocks[0]->text, $elements));
    }

    #[Test]
    public function pageWithoutContentElementsIsSplitAtItsHeadingsWithTheFallback(): void
    {
        $html = '<body><!--TYPO3SEARCH_begin--><div id="main"><p>Welcome.</p><a id="c5"></a></div>'
            . '<h2 id="prices">Prices</h2><p>Ten euros.</p><h2>Opening hours</h2><p>Monday to Friday.</p><!--TYPO3SEARCH_end--></body>';

        $elements = (new ChunkExtractor())->extract($html, self::configuration(detection: ContentElementDetection::Wrapper, headingFallback: true));

        $this->assertSame(
            [
                [
                    'anchor' => '',
                    'headingPath' => [],
                    'blocks' => [
                        ['text', 'Welcome.'],
                    ],
                ],
                [
                    'anchor' => 'c5',
                    'headingPath' => ['Prices'],
                    'blocks' => [
                        ['heading', 'Prices'],
                        ['text', 'Ten euros.'],
                    ],
                ],
                [
                    'anchor' => 'c5',
                    'headingPath' => ['Opening hours'],
                    'blocks' => [
                        ['heading', 'Opening hours'],
                        ['text', 'Monday to Friday.'],
                    ],
                ],
            ],
            $this->normalize($elements)
        );
    }

    #[Test]
    public function withoutTheFallbackAPageWithoutContentElementsYieldsNothing(): void
    {
        $html = '<body><h2>Prices</h2><p>Ten euros.</p></body>';

        $this->assertSame([], (new ChunkExtractor())->extract($html, self::configuration()));
    }

    #[Test]
    public function nestedContentElementsCarryTheHeadingOfTheirContainer(): void
    {
        $elements = (new ChunkExtractor())->extract($this->fixture('Containers.html'), self::configuration());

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
        $elements = (new ChunkExtractor())->extract($this->fixture('BrokenMarkup.html'), self::configuration());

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
        $elements = (new ChunkExtractor())->extract($this->fixture('WithoutMarkers.html'), self::configuration(elementPattern: '/^content-[0-9]+$/'));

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
        $elements = (new ChunkExtractor())->extract($this->fixture('WithoutMarkers.html'), self::configuration());

        $this->assertSame([], $elements);
    }

    private static function configuration(
        ContentElementDetection $detection = ContentElementDetection::Auto,
        string $elementAttribute = 'id',
        string $elementPattern = '/^c[0-9]+$/',
        bool $headingFallback = false,
    ): ChunkingConfiguration {
        return new ChunkingConfiguration(true, $detection, $elementAttribute, $elementPattern, $headingFallback, 20, 1500, 150);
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
