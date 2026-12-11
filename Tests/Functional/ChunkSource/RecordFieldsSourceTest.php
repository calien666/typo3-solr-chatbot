<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\ChunkSource;

use ApacheSolrForTypo3\Solr\System\Solr\Document\Document;
use Calien\SolrChatbot\ChunkSource\RecordFieldsSource;
use Calien\SolrChatbot\Domain\ChunkingConfiguration;
use Calien\SolrChatbot\Domain\ChunkSourceContext;
use Calien\SolrChatbot\Domain\ContentElementDetection;
use Calien\SolrChatbot\Domain\ContentElementText;
use Calien\SolrChatbot\Domain\RecordChunkMapping;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SBUERK\TYPO3\Testing\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Site\SiteFinder;

final class RecordFieldsSourceTest extends AbstractFunctionalTestCase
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
        'ES' => [
            'id' => 3,
            'title' => 'Español',
            'locale' => 'es_ES.UTF-8',
        ],
    ];

    private const RECORD_TEXT = '|New notice periods|New notice periods / Contracts get shorter notice periods. / '
        . 'Contracts can be ended with one month notice. / Exceptions / Not for contracts before 2020.';

    protected array $testExtensionsToLoad = [
        'apache-solr-for-typo3/solr',
        'calien/solr-chatbot',
        __DIR__ . '/../Fixtures/Extensions/solr_chatbot_record_fixture',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Records.csv');
        $this->writeSiteConfiguration(
            'records',
            $this->buildSiteConfiguration(1, 'http://localhost/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DE', '/de/'),
                $this->buildLanguageConfiguration('ES', '/es/', [], 'free'),
            ]
        );
    }

    public static function recordsDataProvider(): \Generator
    {
        yield 'configured fields, the first one as heading' => [
            'uid' => 1,
            'languageId' => 0,
            'userGroups' => [0],
            'relation' => '',
            'expected' => [self::RECORD_TEXT],
        ];
        yield 'related content elements the visitors see' => [
            'uid' => 1,
            'languageId' => 0,
            'userGroups' => [0],
            'relation' => 'content_elements',
            'expected' => [
                self::RECORD_TEXT,
                'c60|Background|Background / The law changed in 2026.',
            ],
        ];
        yield 'related content elements of a user group' => [
            'uid' => 1,
            'languageId' => 0,
            'userGroups' => [7],
            'relation' => 'content_elements',
            'expected' => [
                self::RECORD_TEXT,
                'c60|Background|Background / The law changed in 2026.',
                'c61|Members only|Members only / Details for members.',
            ],
        ];
        yield 'translated record without translated content elements' => [
            'uid' => 1,
            'languageId' => 1,
            'userGroups' => [0],
            'relation' => 'content_elements',
            'expected' => [
                '|Neue Kündigungsfristen|Neue Kündigungsfristen / Verträge bekommen kürzere Fristen. / Verträge sind mit einem Monat kündbar.',
            ],
        ];
        yield 'free mode: the translated record and its own content elements' => [
            'uid' => 1,
            'languageId' => 3,
            'userGroups' => [0],
            'relation' => 'content_elements',
            'expected' => [
                '|Nuevos plazos|Nuevos plazos / Plazos más cortos. / Los contratos se pueden rescindir con un mes.',
                'c80|Contexto|Contexto / La ley cambió en 2026.',
            ],
        ];
        yield 'record of several groups: only content elements every one of the groups sees' => [
            'uid' => 5,
            'languageId' => 0,
            'userGroups' => [3, 4],
            'relation' => 'content_elements',
            'expected' => [
                '|Partner news|Partner news / News for partners. / Partners of groups 3 and 4 read this.',
                'c70|Public background|Public background / Everyone may read this.',
                'c72|Groups 3 and 4|Groups 3 and 4 / Groups 3 and 4 may read this.',
            ],
        ];
        yield 'record of any login or group 3: no content element of group 3' => [
            'uid' => 7,
            'languageId' => 0,
            'userGroups' => [-2, 3],
            'relation' => 'content_elements',
            'expected' => [
                '|Login news|Login news / News for logged-in visitors. / Any login or group 3.',
                'c90|Public login background|Public login background / Everyone may read this.',
            ],
        ];
        yield 'record of guests or group 3: no content element for any login' => [
            'uid' => 8,
            'languageId' => 0,
            'userGroups' => [-1, 3],
            'relation' => 'content_elements',
            'expected' => [
                '|Guest news|Guest news / News for guests. / Guests or group 3.',
                'c92|Public guest background|Public guest background / Everyone may read this too.',
            ],
        ];
    }

    /**
     * @param list<int> $userGroups The frontend user groups of the record's access
     * @param list<string> $expected
     */
    #[Test]
    #[DataProvider('recordsDataProvider')]
    public function textsAreTheFieldsAndContentElementsOfTheRecord(int $uid, int $languageId, array $userGroups, string $relation, array $expected): void
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('records');
        $context = new ChunkSourceContext(
            site: $site,
            language: $site->getLanguageById($languageId),
            table: 'tx_solrchatbotfixture_item',
            uid: $uid,
            document: new Document(),
            chunking: new ChunkingConfiguration(true, ContentElementDetection::Auto, 'id', '/^c[0-9]+$/', false, 20, 1500, 150),
            userGroups: $userGroups,
            mapping: new RecordChunkMapping('recordFields', 'tx_solrchatbotfixture_item', ['title', 'teaser', 'bodytext'], $relation),
        );

        $texts = $this->get(RecordFieldsSource::class)->texts($context);

        $this->assertSame($expected, array_map(self::describe(...), $texts));
    }

    #[Test]
    public function deletedRecordHasNoTexts(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_solrchatbotfixture_item')
            ->update('tx_solrchatbotfixture_item', ['deleted' => 1], ['uid' => 1]);
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('records');
        $context = new ChunkSourceContext(
            site: $site,
            language: $site->getDefaultLanguage(),
            table: 'tx_solrchatbotfixture_item',
            uid: 1,
            document: new Document(),
            chunking: new ChunkingConfiguration(true, ContentElementDetection::Auto, 'id', '/^c[0-9]+$/', false, 20, 1500, 150),
            userGroups: [0],
            mapping: new RecordChunkMapping('recordFields', 'tx_solrchatbotfixture_item', ['title'], 'content_elements'),
        );

        $this->assertSame([], $this->get(RecordFieldsSource::class)->texts($context));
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
