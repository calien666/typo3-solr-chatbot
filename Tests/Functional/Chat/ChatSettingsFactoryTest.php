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
}
