<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Configuration;

use Calien\SolrChatbot\Domain\AddressForm;
use Calien\SolrChatbot\Domain\ChatConfiguration;
use Calien\SolrChatbot\Exception\InvalidSiteSettingException;
use Calien\SolrChatbot\Exception\MissingSiteSettingException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;

/**
 * The only place that reads the chat settings of a site. Pass `$site->getSettings()`.
 */
#[Autoconfigure(public: true)]
final class ChatConfigurationFactory
{
    public function fromSiteSettings(SiteSettings $settings): ChatConfiguration
    {
        $model = trim((string)$settings->get('solrChatbot.chat.model', ''));
        if ($model === '') {
            throw new MissingSiteSettingException('Site setting solrChatbot.chat.model is missing or empty.', 1796944502);
        }
        $configuration = new ChatConfiguration(
            model: $model,
            systemPrompt: trim((string)$settings->get('solrChatbot.chat.systemPrompt', '')),
            noAnswerText: trim((string)$settings->get('solrChatbot.chat.noAnswerText', '')),
            maximumQuestionLength: $this->requireInt($settings, 'solrChatbot.chat.maximumQuestionLength'),
            maximumHistoryTurns: $this->requireInt($settings, 'solrChatbot.chat.maximumHistoryTurns'),
            timeout: $this->requireInt($settings, 'solrChatbot.chat.timeout'),
            rateLimit: $this->requireInt($settings, 'solrChatbot.rateLimit.requests'),
            rateLimitInterval: $this->requireInt($settings, 'solrChatbot.rateLimit.interval'),
            noticeText: trim((string)$settings->get('solrChatbot.chat.noticeText', '')),
            maximumConcurrentAnswers: $this->requireInt($settings, 'solrChatbot.concurrency.maximumAnswers'),
            maximumAnswerTime: $this->requireInt($settings, 'solrChatbot.concurrency.maximumAnswerTime'),
            temperature: $this->temperature(trim((string)$settings->get('solrChatbot.chat.temperature', ''))),
            contextLength: $settings->has('solrChatbot.chat.contextLength') ? $this->requireInt($settings, 'solrChatbot.chat.contextLength') : 0,
            timezone: trim((string)$settings->get('solrChatbot.chat.timezone', '')),
            addressForm: $this->addressForm($settings),
        );
        $this->validate($configuration);
        $this->validateModelOptions($configuration);
        return $configuration;
    }

    private function temperature(string $value): ?float
    {
        if ($value === '') {
            return null;
        }
        if (!is_numeric($value) || (float)$value < 0) {
            throw new InvalidSiteSettingException(sprintf('The temperature "%s" must be empty or a number of at least 0.', $value), 1797031679);
        }
        return (float)$value;
    }

    private function validateModelOptions(ChatConfiguration $configuration): void
    {
        if ($configuration->contextLength < 0) {
            throw new InvalidSiteSettingException(sprintf('The context length %d must be at least 0.', $configuration->contextLength), 1797031680);
        }
        if ($configuration->timezone !== '' && !in_array($configuration->timezone, \DateTimeZone::listIdentifiers(), true)) {
            throw new InvalidSiteSettingException(sprintf('The time zone "%s" is unknown.', $configuration->timezone), 1797031681);
        }
    }

    private function addressForm(SiteSettings $settings): AddressForm
    {
        $value = (string)$settings->get('solrChatbot.addressForm', AddressForm::Formal->value);
        return AddressForm::tryFrom($value) ?? throw new InvalidSiteSettingException(
            sprintf('The address form "%s" is neither "formal" nor "informal".', $value),
            1797015756
        );
    }

    private function requireInt(SiteSettings $settings, string $identifier): int
    {
        $value = $settings->get($identifier);
        if (!is_int($value) && (!is_string($value) || !is_numeric($value))) {
            throw new MissingSiteSettingException(sprintf('Site setting %s is missing or not a number.', $identifier), 1796944503);
        }
        return (int)$value;
    }

    private function validate(ChatConfiguration $configuration): void
    {
        if ($configuration->maximumQuestionLength < 1 || $configuration->maximumHistoryTurns < 0) {
            throw new InvalidSiteSettingException(
                sprintf('The maximum question length %d must be at least 1 and the history turns %d at least 0.', $configuration->maximumQuestionLength, $configuration->maximumHistoryTurns),
                1796944504
            );
        }
        if ($configuration->timeout < 1) {
            throw new InvalidSiteSettingException(sprintf('The chat timeout %d must be at least 1 second.', $configuration->timeout), 1796944505);
        }
        if ($configuration->rateLimit < 1 || $configuration->rateLimitInterval < 1) {
            throw new InvalidSiteSettingException(
                sprintf('The rate limit of %d requests per %d seconds needs at least 1 request and 1 second.', $configuration->rateLimit, $configuration->rateLimitInterval),
                1796944506
            );
        }
        if ($configuration->maximumConcurrentAnswers < 0 || $configuration->maximumAnswerTime < 1) {
            throw new InvalidSiteSettingException(
                sprintf('The %d concurrent answers must be at least 0 and the answer time %d at least 1 second.', $configuration->maximumConcurrentAnswers, $configuration->maximumAnswerTime),
                1796979375
            );
        }
    }
}
