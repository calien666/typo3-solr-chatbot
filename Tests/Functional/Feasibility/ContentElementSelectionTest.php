<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Feasibility;

use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SBUERK\TYPO3\Testing\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Context\LanguageAspectFactory;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\EndTimeRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendGroupRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\HiddenRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\StartTimeRestriction;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * Pins that the core APIs the contentElements chunk source relies on select the same content elements, with the
 * same uid, as the frontend renders for a language and a set of frontend user groups.
 */
final class ContentElementSelectionTest extends AbstractFunctionalTestCase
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

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ContentElementSite.csv');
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

    public static function variants(): \Generator
    {
        yield 'default language, anonymous' => [
            'languageId' => 0,
            'frontendUserId' => 0,
            'groups' => [0, -1],
            'expected' => '10=Ten;11=Eleven;17=Hide at login;18=All languages;',
        ];
        yield 'default language, member of group 7' => [
            'languageId' => 0,
            'frontendUserId' => 1,
            'groups' => [0, -2, 7],
            'expected' => '10=Ten;11=Eleven;15=Members of group 7;16=Any login;18=All languages;',
        ];
        yield 'strict mode keeps the uid of the default language and drops untranslated elements' => [
            'languageId' => 1,
            'frontendUserId' => 0,
            'groups' => [0, -1],
            'expected' => '10=Zehn;18=All languages;',
        ];
        yield 'fallback mode shows untranslated elements in the default language' => [
            'languageId' => 2,
            'frontendUserId' => 0,
            'groups' => [0, -1],
            'expected' => '10=Ten;11=Onze;17=Hide at login;18=All languages;',
        ];
        yield 'free mode shows the records of the language with their own uid' => [
            'languageId' => 3,
            'frontendUserId' => 0,
            'groups' => [0, -1],
            'expected' => '30=Libre;31=Diez;18=All languages;',
        ];
    }

    /**
     * @param list<int> $groups
     */
    #[Test]
    #[DataProvider('variants')]
    public function coreApisSelectTheContentElementsTheFrontendRenders(
        int $languageId,
        int $frontendUserId,
        array $groups,
        string $expected,
    ): void {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('content');
        $language = $site->getLanguageById($languageId);
        $context = (new InternalRequestContext())->withFrontendUserId($frontendUserId);
        $response = $this->executeFrontendSubRequest(new InternalRequest((string)$language->getBase()), $context);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('[' . $expected . ']', trim((string)$response->getBody()));

        $aspect = LanguageAspectFactory::createFromSiteLanguage($language);
        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable('tt_content');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(new DeletedRestriction())
            ->add(new HiddenRestriction())
            ->add(new StartTimeRestriction(time()))
            ->add(new EndTimeRestriction(time()))
            ->add(new FrontendGroupRestriction($groups));
        $result = $queryBuilder
            ->select('*')
            ->from('tt_content')
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter(1, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('sys_language_uid', $queryBuilder->createNamedParameter(
                    [$aspect->doOverlays() ? 0 : $aspect->getContentId(), -1],
                    Connection::PARAM_INT_ARRAY
                ))
            )
            ->orderBy('sorting')
            ->executeQuery();
        $selected = '';
        $pageRepository = $this->get(PageRepository::class);
        while ($row = $result->fetchAssociative()) {
            $row = $aspect->doOverlays() ? $pageRepository->getLanguageOverlay('tt_content', $row, $aspect) : $row;
            if ($row !== null) {
                $selected .= $row['uid'] . '=' . $row['header'] . ';';
            }
        }
        $this->assertSame($expected, $selected);
    }
}
