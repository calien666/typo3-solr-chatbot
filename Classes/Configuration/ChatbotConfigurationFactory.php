<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Configuration;

use Calien\SolrChatbot\Domain\ChatbotConfiguration;
use Calien\SolrChatbot\Exception\MissingSiteSettingException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;

/**
 * The only place that reads the chatbot's site settings. Pass `$site->getSettings()`.
 */
#[Autoconfigure(public: true)]
final class ChatbotConfigurationFactory
{
    public function fromSiteSettings(SiteSettings $settings): ChatbotConfiguration
    {
        return new ChatbotConfiguration(
            ollamaUrl: $this->requireString($settings, 'solrChatbot.ollama.url'),
            embeddingModel: $this->requireString($settings, 'solrChatbot.ollama.embeddingModel'),
        );
    }

    private function requireString(SiteSettings $settings, string $identifier): string
    {
        $value = $settings->get($identifier);
        if (!is_string($value) || trim($value) === '') {
            throw new MissingSiteSettingException(sprintf('Site setting %s is missing or empty.', $identifier), 1796940380);
        }
        return trim($value);
    }
}
