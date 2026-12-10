<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Configuration;

use Calien\SolrChatbot\Configuration\ChatbotConfigurationFactory;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Site\SiteSettingsFactory;

final class ChatbotSiteSettingsTest extends AbstractFunctionalTestCase
{
    #[Test]
    public function siteSetProvidesOllamaDefaults(): void
    {
        $settings = $this->get(SiteSettingsFactory::class)->composeSettings([], ['calien/solr-chatbot']);

        $configuration = $this->get(ChatbotConfigurationFactory::class)->fromSiteSettings($settings);

        $this->assertSame('http://localhost:11434', $configuration->ollamaUrl);
        $this->assertSame('embeddinggemma', $configuration->embeddingModel);
    }

    #[Test]
    public function siteOverridesOllamaSettings(): void
    {
        $settings = $this->get(SiteSettingsFactory::class)->composeSettings([
            'solrChatbot' => [
                'ollama' => [
                    'url' => 'http://ollama:11434',
                    'embeddingModel' => 'embeddinggemma:300m',
                ],
            ],
        ], ['calien/solr-chatbot']);

        $configuration = $this->get(ChatbotConfigurationFactory::class)->fromSiteSettings($settings);

        $this->assertSame('http://ollama:11434', $configuration->ollamaUrl);
        $this->assertSame('embeddinggemma:300m', $configuration->embeddingModel);
    }
}
