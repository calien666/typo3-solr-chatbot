<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Indexing;

use ApacheSolrForTypo3\Solr\System\Solr\Document\Document;
use Calien\SolrChatbot\Domain\ChunkingConfiguration;
use Calien\SolrChatbot\Domain\ChunkSourceContext;
use Calien\SolrChatbot\Domain\ContentElementDetection;
use Calien\SolrChatbot\Domain\RecordChunkMapping;
use Calien\SolrChatbot\Exception\InvalidRecordChunkMappingException;
use Calien\SolrChatbot\Indexing\ChunkDateResolver;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Site\Entity\Site;

final class ChunkDateResolverTest extends AbstractFunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'apache-solr-for-typo3/solr',
        'calien/solr-chatbot',
        __DIR__ . '/../Fixtures/Extensions/solr_chatbot_record_fixture',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ChunkDates.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ChunkDateRecords.csv');
    }

    #[Test]
    #[DataProvider('pagesDataProvider')]
    public function pageDateIsItsLastUpdatedDateElseItsLastChange(int $uid, ?string $expected): void
    {
        $date = $this->get(ChunkDateResolver::class)->resolve(self::context('pages', $uid));

        $this->assertSame($expected, $date?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'));
    }

    public static function pagesDataProvider(): \Generator
    {
        yield 'page with last updated date' => [
            'uid' => 2,
            'expected' => '2026-03-01T09:15:00Z',
        ];
        yield 'page with its last change only' => [
            'uid' => 3,
            'expected' => '2026-05-28T20:26:40Z',
        ];
        yield 'page without dates' => [
            'uid' => 4,
            'expected' => null,
        ];
        yield 'page that does not exist' => [
            'uid' => 99,
            'expected' => null,
        ];
    }

    #[Test]
    #[DataProvider('translatedPagesDataProvider')]
    public function translatedPageDateIsTheDateOfItsTranslation(int $uid, ?string $expected): void
    {
        $date = $this->get(ChunkDateResolver::class)->resolve(self::context('pages', $uid, null, 1));

        $this->assertSame($expected, $date?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'));
    }

    public static function translatedPagesDataProvider(): \Generator
    {
        yield 'translation with its own last updated date' => [
            'uid' => 2,
            'expected' => '2026-09-21T14:13:20Z',
        ];
        yield 'translation with its own last change only' => [
            'uid' => 3,
            'expected' => '2026-07-25T17:20:00Z',
        ];
        yield 'deleted translation falls back to the default language' => [
            'uid' => 4,
            'expected' => null,
        ];
    }

    #[Test]
    #[DataProvider('recordsDataProvider')]
    public function recordDateIsTheDateFieldOfItsMapping(int $uid, string $dateField, ?string $expected): void
    {
        $context = self::context('tx_solrchatbotfixture_item', $uid, new RecordChunkMapping(
            source: 'recordFields',
            table: 'tx_solrchatbotfixture_item',
            fields: ['title'],
            dateField: $dateField,
        ));

        $date = $this->get(ChunkDateResolver::class)->resolve($context);

        $this->assertSame($expected, $date?->format('Y-m-d H:i'));
    }

    public static function recordsDataProvider(): \Generator
    {
        yield 'news with a timestamp' => [
            'uid' => 1,
            'dateField' => 'datetime',
            'expected' => (new \DateTimeImmutable('@1772356500'))->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i'),
        ];
        yield 'event with a date column' => [
            'uid' => 2,
            'dateField' => 'start_date',
            'expected' => '2026-09-14 12:00',
        ];
        yield 'event without date' => [
            'uid' => 3,
            'dateField' => 'start_date',
            'expected' => null,
        ];
        yield 'mapping without date field' => [
            'uid' => 1,
            'dateField' => '',
            'expected' => null,
        ];
    }

    #[Test]
    public function dateFieldThatIsNoColumnOfTheTableIsRejected(): void
    {
        $context = self::context('tx_solrchatbotfixture_item', 1, new RecordChunkMapping(
            source: 'recordFields',
            table: 'tx_solrchatbotfixture_item',
            dateField: 'publish_date',
        ));

        $this->expectException(InvalidRecordChunkMappingException::class);
        $this->expectExceptionCode(1797031682);

        $this->get(ChunkDateResolver::class)->resolve($context);
    }

    private static function context(string $table, int $uid, ?RecordChunkMapping $mapping = null, int $languageId = 0): ChunkSourceContext
    {
        $site = new Site('indexing', 1, [
            'base' => 'http://localhost/',
            'languages' => [
                [
                    'languageId' => 0,
                    'title' => 'English',
                    'locale' => 'en_US.UTF-8',
                    'base' => '/',
                ],
                [
                    'languageId' => 1,
                    'title' => 'German',
                    'locale' => 'de_DE.UTF-8',
                    'base' => '/de/',
                ],
            ],
        ]);
        $document = new Document();
        $document->setField('id', sprintf('a1b2/%s/%d/0/0/0', $table, $uid));
        return new ChunkSourceContext(
            site: $site,
            language: $site->getLanguageById($languageId),
            table: $table,
            uid: $uid,
            document: $document,
            chunking: new ChunkingConfiguration(true, ContentElementDetection::Auto, 'id', '/^c[0-9]+$/', false, 20, 1500, 150),
            userGroups: [0, -1],
            mapping: $mapping,
        );
    }
}
