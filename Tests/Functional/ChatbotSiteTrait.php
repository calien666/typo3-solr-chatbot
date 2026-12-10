<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional;

use ApacheSolrForTypo3\Solr\System\Cache\TwoLevelCache;
use ApacheSolrForTypo3\Solr\System\Util\SiteUtility;
use SBUERK\TYPO3\Testing\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Site "chatbot" with the chatbot set, English in core_en and German in core_de, Solr on the WireMock server.
 * Call resetSolrCaches() in tearDown(): EXT:solr caches sites and languages in static properties.
 */
trait ChatbotSiteTrait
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
    ];

    /**
     * @param array<non-empty-string, mixed> $solrConnection Additional solr_* keys of the site configuration
     * @param array<int, array<non-empty-string, mixed>> $languageSolrConnections solr_* keys per language id, which
     *                                                                         take precedence over the site's
     */
    private function writeChatbotSite(string $ollamaUrl, array $solrConnection = [], array $languageSolrConnections = []): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/ChatbotSite.csv');
        $mock = parse_url((string)getenv('MOCK_BASE_URL'));
        $this->writeSiteConfiguration(
            'chatbot',
            $this->buildSiteConfiguration(1, 'http://localhost/', 'Home', array_merge([
                'dependencies' => [
                    'calien/solr-chatbot',
                ],
                'settings' => [
                    'solrChatbot' => [
                        'ollama' => [
                            'url' => $ollamaUrl,
                            'embeddingModel' => 'embeddinggemma',
                        ],
                    ],
                ],
                'solr_enabled_read' => true,
                'solr_scheme_read' => 'http',
                'solr_host_read' => $mock['host'] ?? '',
                'solr_port_read' => $mock['port'] ?? 80,
            ], $solrConnection)),
            [
                array_merge($this->buildDefaultLanguageConfiguration('EN', '/'), [
                    'solr_core_read' => 'core_en',
                ], $languageSolrConnections[0] ?? []),
                array_merge($this->buildLanguageConfiguration('DE', '/de/'), [
                    'solr_core_read' => 'core_de',
                ], $languageSolrConnections[1] ?? []),
            ]
        );
    }

    private function resetSolrCaches(): void
    {
        GeneralUtility::makeInstance(TwoLevelCache::class, 'runtime')->flush();
        SiteUtility::reset();
    }
}
