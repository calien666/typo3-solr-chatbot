<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Chat;

use Calien\SolrChatbot\Chat\ChatSettingsFactory;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use Calien\SolrChatbot\Tests\Functional\ChatbotSiteTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Site\SiteFinder;

final class ChatSettingsFactoryTest extends AbstractFunctionalTestCase
{
    use ChatbotSiteTrait;

    protected function tearDown(): void
    {
        $this->resetSolrCaches();
        parent::tearDown();
    }

    #[Test]
    #[DataProvider('siteLanguages')]
    public function emptyNoAnswerTextFallsBackToTheLabelOfTheSiteLanguage(int $languageId, string $expected): void
    {
        $this->writeChatbotSite('http://ollama:11434');
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('chatbot');

        $settings = $this->get(ChatSettingsFactory::class)->forSite($site, $site->getLanguageById($languageId));

        $this->assertSame($expected, $settings->chat->noAnswerText);
    }

    public static function siteLanguages(): \Generator
    {
        yield 'English' => [
            'languageId' => 0,
            'expected' => 'I cannot answer this question from the content of this website.',
        ];
        yield 'German' => [
            'languageId' => 1,
            'expected' => 'Diese Frage kann ich mit den Inhalten dieser Website nicht beantworten.',
        ];
    }

    #[Test]
    public function configuredNoAnswerTextIsUsedInEveryLanguage(): void
    {
        $this->writeChatbotSite('http://ollama:11434', [
            'settings' => [
                'solrChatbot' => [
                    'ollama' => [
                        'url' => 'http://ollama:11434',
                        'embeddingModel' => 'embeddinggemma',
                    ],
                    'chat' => [
                        'noAnswerText' => 'Please call us.',
                    ],
                ],
            ],
        ]);
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('chatbot');

        foreach ([0, 1] as $languageId) {
            $settings = $this->get(ChatSettingsFactory::class)->forSite($site, $site->getLanguageById($languageId));

            $this->assertSame('Please call us.', $settings->chat->noAnswerText);
        }
    }

    #[Test]
    #[DataProvider('noticeLanguages')]
    public function defaultNoticeIsTheLabelOfTheSiteLanguage(int $languageId, string $expected): void
    {
        $this->writeChatbotSite('http://ollama:11434');
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('chatbot');

        $settings = $this->get(ChatSettingsFactory::class)->forSite($site, $site->getLanguageById($languageId));

        $this->assertSame($expected, $settings->chat->noticeText);
    }

    public static function noticeLanguages(): \Generator
    {
        yield 'English' => [
            'languageId' => 0,
            'expected' => 'The linked pages are binding. Please check dates, deadlines and fees there.',
        ];
        yield 'German' => [
            'languageId' => 1,
            'expected' => 'Verbindlich sind die verlinkten Seiten. Bitte prüfen Sie Termine, Fristen und Gebühren dort.',
        ];
    }

    #[Test]
    #[DataProvider('configuredNotices')]
    public function configuredNoticeIsUsedInEveryLanguage(string $noticeText, string $expected): void
    {
        $this->writeChatbotSite('http://ollama:11434', [
            'settings' => [
                'solrChatbot' => [
                    'ollama' => [
                        'url' => 'http://ollama:11434',
                        'embeddingModel' => 'embeddinggemma',
                    ],
                    'chat' => [
                        'noticeText' => $noticeText,
                    ],
                ],
            ],
        ]);
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('chatbot');

        foreach ([0, 1] as $languageId) {
            $settings = $this->get(ChatSettingsFactory::class)->forSite($site, $site->getLanguageById($languageId));

            $this->assertSame($expected, $settings->chat->noticeText);
        }
    }

    public static function configuredNotices(): \Generator
    {
        yield 'own text' => [
            'noticeText' => 'Only the examination regulations are binding.',
            'expected' => 'Only the examination regulations are binding.',
        ];
        yield 'empty switches the notice off' => [
            'noticeText' => '',
            'expected' => '',
        ];
    }

    #[Test]
    #[DataProvider('informalNotices')]
    public function informalSiteGetsTheInformalNoticeOfItsLanguage(int $languageId, string $expected): void
    {
        $this->writeChatbotSite('http://ollama:11434', [
            'settings' => [
                'solrChatbot' => [
                    'ollama' => [
                        'url' => 'http://ollama:11434',
                        'embeddingModel' => 'embeddinggemma',
                    ],
                    'addressForm' => 'informal',
                ],
            ],
        ]);
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('chatbot');

        $settings = $this->get(ChatSettingsFactory::class)->forSite($site, $site->getLanguageById($languageId));

        $this->assertSame($expected, $settings->chat->noticeText);
    }

    public static function informalNotices(): \Generator
    {
        yield 'English' => [
            'languageId' => 0,
            'expected' => 'The linked pages are binding. Please check dates, deadlines and fees there.',
        ];
        yield 'German' => [
            'languageId' => 1,
            'expected' => 'Verbindlich sind die verlinkten Seiten. Bitte prüfe Termine, Fristen und Gebühren dort.',
        ];
    }

    #[Test]
    #[DataProvider('siteLanguages')]
    public function informalSiteFallsBackToTheLabelWithoutInformalVariant(int $languageId, string $expected): void
    {
        $this->writeChatbotSite('http://ollama:11434', [
            'settings' => [
                'solrChatbot' => [
                    'ollama' => [
                        'url' => 'http://ollama:11434',
                        'embeddingModel' => 'embeddinggemma',
                    ],
                    'addressForm' => 'informal',
                    'chat' => [
                        'noticeText' => 'LLL:EXT:solr_chatbot/Resources/Private/Language/chat.xlf:noAnswer',
                    ],
                ],
            ],
        ]);
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('chatbot');

        $settings = $this->get(ChatSettingsFactory::class)->forSite($site, $site->getLanguageById($languageId));

        $this->assertSame($expected, $settings->chat->noticeText);
        $this->assertSame($expected, $settings->chat->noAnswerText);
    }
}
