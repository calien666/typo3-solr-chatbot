<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Chat;

use ApacheSolrForTypo3\Solr\Domain\Site\SiteHashService;
use Calien\SolrChatbot\Configuration\ChatbotConfigurationFactory;
use Calien\SolrChatbot\Configuration\ChatConfigurationFactory;
use Calien\SolrChatbot\Configuration\RetrievalConfigurationFactory;
use Calien\SolrChatbot\Domain\AddressForm;
use Calien\SolrChatbot\Domain\ChatConfiguration;
use Calien\SolrChatbot\Domain\ChatSettings;
use Calien\SolrChatbot\Domain\RetrievalScope;
use Calien\SolrChatbot\Solr\SolrCoreResolver;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Builds what ChatService needs for a site: the settings, and the scope of one visitor in one language.
 */
final readonly class ChatSettingsFactory
{
    public function __construct(
        private ChatbotConfigurationFactory $chatbotConfigurationFactory,
        private ChatConfigurationFactory $chatConfigurationFactory,
        private RetrievalConfigurationFactory $retrievalConfigurationFactory,
        private SolrCoreResolver $coreResolver,
        private SiteHashService $siteHashService,
        private LanguageServiceFactory $languageServiceFactory,
    ) {}

    public function isEnabled(Site $site): bool
    {
        return $site->getSettings()->has('solrChatbot.enabled') && (bool)$site->getSettings()->get('solrChatbot.enabled');
    }

    /**
     * Without a configured "no answer" text, the label of the language is used; an `LLL:` reference as notice text is
     * translated into the language. With the informal address form, both labels are looked up with `.informal`
     * appended to their key first.
     */
    public function forSite(Site $site, SiteLanguage $language): ChatSettings
    {
        $settings = $site->getSettings();
        return new ChatSettings(
            $this->chatbotConfigurationFactory->fromSiteSettings($settings),
            $this->withTexts($this->chatConfigurationFactory->fromSiteSettings($settings), $language),
            $this->retrievalConfigurationFactory->fromSiteSettings($settings),
        );
    }

    private function withTexts(ChatConfiguration $chat, SiteLanguage $language): ChatConfiguration
    {
        $languageService = $this->languageServiceFactory->createFromSiteLanguage($language);
        return new ChatConfiguration(
            model: $chat->model,
            systemPrompt: $chat->systemPrompt,
            noAnswerText: $chat->noAnswerText !== ''
                ? $chat->noAnswerText
                : $this->label($languageService, 'LLL:EXT:solr_chatbot/Resources/Private/Language/chat.xlf:noAnswer', $chat->addressForm),
            maximumQuestionLength: $chat->maximumQuestionLength,
            maximumHistoryTurns: $chat->maximumHistoryTurns,
            timeout: $chat->timeout,
            rateLimit: $chat->rateLimit,
            rateLimitInterval: $chat->rateLimitInterval,
            noticeText: str_starts_with($chat->noticeText, 'LLL:')
                ? $this->label($languageService, $chat->noticeText, $chat->addressForm)
                : $chat->noticeText,
            maximumConcurrentAnswers: $chat->maximumConcurrentAnswers,
            maximumAnswerTime: $chat->maximumAnswerTime,
            temperature: $chat->temperature,
            contextLength: $chat->contextLength,
            timezone: $chat->timezone,
            addressForm: $chat->addressForm,
        );
    }

    private function label(LanguageService $languageService, string $reference, AddressForm $addressForm): string
    {
        $informal = $addressForm === AddressForm::Informal ? $languageService->sL($reference . '.informal') : '';
        return $informal !== '' ? $informal : $languageService->sL($reference);
    }

    /**
     * @param list<int> $userGroups The frontend user groups of the visitor, including 0 and -1 or -2
     * @return RetrievalScope|null null when the language has no Solr core
     */
    public function scope(Site $site, int $languageId, array $userGroups): ?RetrievalScope
    {
        $core = $this->coreResolver->forSiteLanguage($site, $languageId);
        if ($core === null) {
            return null;
        }
        return new RetrievalScope($core, $this->siteHashService->getSiteHash($site), $userGroups);
    }
}
