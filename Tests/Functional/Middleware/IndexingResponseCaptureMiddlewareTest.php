<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Middleware;

use ApacheSolrForTypo3\Solr\System\Cache\TwoLevelCache;
use ApacheSolrForTypo3\Solr\System\Util\SiteUtility;
use Calien\SolrChatbot\Indexing\CapturedPageHtml;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;
use SBUERK\TYPO3\Testing\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * The capture during EXT:solr's indexing is proven by Feasibility\PageHtmlCaptureTest.
 */
final class IndexingResponseCaptureMiddlewareTest extends AbstractFunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const LANGUAGE_PRESETS = [
        'EN' => [
            'id' => 0,
            'title' => 'English',
            'locale' => 'en_US.UTF-8',
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/IndexingSite.csv');
        $this->writeSiteConfiguration(
            'indexing',
            $this->buildSiteConfiguration(1, 'http://localhost/'),
            [$this->buildDefaultLanguageConfiguration('EN', '/')]
        );
    }

    protected function tearDown(): void
    {
        GeneralUtility::makeInstance(TwoLevelCache::class, 'runtime')->flush();
        SiteUtility::reset();
        parent::tearDown();
    }

    #[Test]
    public function pageRequestOfAVisitorIsNotCaptured(): void
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest('http://localhost/contracts'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('<div id="c11">', (string)$response->getBody());
        $this->assertNull($this->get(CapturedPageHtml::class)->take(2, 0));
    }
}
