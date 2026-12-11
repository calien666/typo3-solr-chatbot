<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\ChunkSource;

use ApacheSolrForTypo3\Solr\System\Solr\Document\Document;
use Calien\SolrChatbot\ChunkSource\ContentElementsSource;
use Calien\SolrChatbot\Domain\ChunkingConfiguration;
use Calien\SolrChatbot\Domain\ChunkSourceContext;
use Calien\SolrChatbot\Domain\ContentElementDetection;
use Calien\SolrChatbot\Domain\ContentElementText;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SBUERK\TYPO3\Testing\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Site\SiteFinder;

final class ContentElementsSourceTest extends AbstractFunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const LANGUAGE_PRESETS = [
        'EN' => [
            'id' => 0,
            'title' => 'English',
            'locale' => 'en_US.UTF-8',
        ],
        'DE' => [
            'id' => 1,
            'title' => 'Deutsch',
            'locale' => 'de_DE.UTF-8',
        ],
        'FR' => [
            'id' => 2,
            'title' => 'Français',
            'locale' => 'fr_FR.UTF-8',
        ],
        'ES' => [
            'id' => 3,
            'title' => 'Español',
            'locale' => 'es_ES.UTF-8',
        ],
    ];

    private const DEFAULT_LANGUAGE_ANONYMOUS = [
        'c10|Notice period|Notice period / Three months to the end of a quarter.',
        'c11|Prices|Prices / Plan | Price / Basic | 10 EUR',
        'c12|Documents|Documents / Signed contract / Terms',
        'c19|Services › Consulting|Consulting / We advise on contracts.',
        'c20||Visible text only.',
        'c21|FAQ|FAQ',
        'c17|Sidebar|Sidebar / Opening hours / Monday to Friday.',
    ];

    protected array $testExtensionsToLoad = [
        'apache-solr-for-typo3/solr',
        'calien/solr-chatbot',
        __DIR__ . '/../Fixtures/Extensions/solr_chatbot_content_fixture',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ContentElements.csv');
        $this->writeSiteConfiguration(
            'content',
            $this->buildSiteConfiguration(1, 'http://localhost/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DE', '/de/'),
                $this->buildLanguageConfiguration('FR', '/fr/', ['EN']),
                $this->buildLanguageConfiguration('ES', '/es/', [], 'free'),
            ]
        );
    }

    public static function variantsDataProvider(): \Generator
    {
        yield 'default language, anonymous visitor, every column' => [
            'languageId' => 0,
            'userGroups' => [0, -1],
            'colPos' => [],
            'typeFields' => [],
            'expected' => self::DEFAULT_LANGUAGE_ANONYMOUS,
        ];
        yield 'member of group 7 also gets the element restricted to the group' => [
            'languageId' => 0,
            'userGroups' => [0, -2, 7],
            'colPos' => [],
            'typeFields' => [],
            'expected' => [
                'c10|Notice period|Notice period / Three months to the end of a quarter.',
                'c11|Prices|Prices / Plan | Price / Basic | 10 EUR',
                'c12|Documents|Documents / Signed contract / Terms',
                'c16|Members|Members / For members of group 7.',
                'c19|Services › Consulting|Consulting / We advise on contracts.',
                'c20||Visible text only.',
                'c21|FAQ|FAQ',
                'c17|Sidebar|Sidebar / Opening hours / Monday to Friday.',
            ],
        ];
        yield 'configured column only, container children follow their container' => [
            'languageId' => 0,
            'userGroups' => [0, -1],
            'colPos' => [0],
            'typeFields' => [],
            'expected' => array_slice(self::DEFAULT_LANGUAGE_ANONYMOUS, 0, 6),
        ];
        yield 'further fields of a content element type' => [
            'languageId' => 0,
            'userGroups' => [0, -1],
            'colPos' => [0],
            'typeFields' => [
                'faq' => ['tx_fixture_answer'],
            ],
            'expected' => [
                ...array_slice(self::DEFAULT_LANGUAGE_ANONYMOUS, 0, 5),
                'c21|FAQ|FAQ / Answer text.',
            ],
        ];
        yield 'strict mode: translated elements only, with the uid of the default language' => [
            'languageId' => 1,
            'userGroups' => [0, -1],
            'colPos' => [],
            'typeFields' => [],
            'expected' => [
                'c10|Kündigungsfrist|Kündigungsfrist / Drei Monate.',
            ],
        ];
        yield 'fallback mode: untranslated elements in the default language' => [
            'languageId' => 2,
            'userGroups' => [0, -1],
            'colPos' => [],
            'typeFields' => [],
            'expected' => [
                'c10|Préavis|Préavis / Trois mois.',
                ...array_slice(self::DEFAULT_LANGUAGE_ANONYMOUS, 1),
            ],
        ];
        yield 'free mode: the records of the language with their own uid' => [
            'languageId' => 3,
            'userGroups' => [0, -1],
            'colPos' => [],
            'typeFields' => [],
            'expected' => [
                'c50|Libre|Libre / Texto libre.',
            ],
        ];
    }

    /**
     * @param list<int> $userGroups
     * @param list<int> $colPos
     * @param array<string, list<string>> $typeFields
     * @param list<string> $expected
     */
    #[Test]
    #[DataProvider('variantsDataProvider')]
    public function textsAreTheContentElementsTheVisitorsOfTheVariantSee(
        int $languageId,
        array $userGroups,
        array $colPos,
        array $typeFields,
        array $expected,
    ): void {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('content');
        $context = new ChunkSourceContext(
            site: $site,
            language: $site->getLanguageById($languageId),
            table: 'pages',
            uid: 1,
            document: new Document(),
            chunking: new ChunkingConfiguration(true, ContentElementDetection::Auto, 'id', '/^c[0-9]+$/', false, 20, 1500, 150, 'contentElements', $colPos, $typeFields),
            userGroups: $userGroups,
        );

        $texts = $this->get(ContentElementsSource::class)->texts($context);

        $this->assertSame($expected, array_map(self::describe(...), $texts));
    }

    private static function describe(ContentElementText $text): string
    {
        $blocks = [];
        foreach ($text->blocks as $block) {
            $blocks[] = $block->text;
        }
        return $text->anchor . '|' . implode(' › ', $text->headingPath) . '|' . implode(' / ', $blocks);
    }
}
