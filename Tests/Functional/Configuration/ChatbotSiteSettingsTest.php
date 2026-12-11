<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Configuration;

use Calien\SolrChatbot\Configuration\ChatbotConfigurationFactory;
use Calien\SolrChatbot\Configuration\ChatConfigurationFactory;
use Calien\SolrChatbot\Configuration\ChunkingConfigurationFactory;
use Calien\SolrChatbot\Configuration\RetrievalConfigurationFactory;
use Calien\SolrChatbot\Domain\AddressForm;
use Calien\SolrChatbot\Domain\ContentElementDetection;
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

    #[Test]
    public function siteSetProvidesChunkingDefaults(): void
    {
        $settings = $this->get(SiteSettingsFactory::class)->composeSettings([], ['calien/solr-chatbot']);

        $configuration = $this->get(ChunkingConfigurationFactory::class)->fromSiteSettings($settings);

        $this->assertTrue($configuration->enabled);
        $this->assertSame(1, preg_match($configuration->elementPattern, 'c42'));
        $this->assertSame(0, preg_match($configuration->elementPattern, 'content'));
        $this->assertSame(ContentElementDetection::Auto, $configuration->detection);
        $this->assertSame('id', $configuration->elementAttribute);
        $this->assertFalse($configuration->headingFallback);
        $this->assertSame(200, $configuration->minimumLength);
        $this->assertSame(1500, $configuration->maximumLength);
        $this->assertSame(150, $configuration->overlap);
    }

    #[Test]
    public function siteSetResolvesTheContentElementSettingsOfASite(): void
    {
        $settings = $this->get(SiteSettingsFactory::class)->composeSettings([
            'solrChatbot' => [
                'chunking' => [
                    'pageSource' => 'contentElements',
                    'colPos' => ['0', '2'],
                    'typeFields' => ['faq:question,answer'],
                ],
            ],
        ], ['calien/solr-chatbot']);

        $configuration = $this->get(ChunkingConfigurationFactory::class)->fromSiteSettings($settings);

        $this->assertSame('contentElements', $configuration->pageSource);
        $this->assertSame([0, 2], $configuration->colPos);
        $this->assertSame(['faq' => ['question', 'answer']], $configuration->typeFields);
    }

    #[Test]
    public function siteSetProvidesRetrievalDefaults(): void
    {
        $settings = $this->get(SiteSettingsFactory::class)->composeSettings([], ['calien/solr-chatbot']);

        $configuration = $this->get(RetrievalConfigurationFactory::class)->fromSiteSettings($settings);

        $this->assertSame(5, $configuration->resultCount);
        $this->assertSame(0.0, $configuration->minimumScore);
        $this->assertSame(60, $configuration->rankConstant);
        $this->assertSame(20, $configuration->vectorTopK);
    }

    #[Test]
    public function siteSetProvidesChatDefaults(): void
    {
        $settings = $this->get(SiteSettingsFactory::class)->composeSettings([], ['calien/solr-chatbot']);

        $configuration = $this->get(ChatConfigurationFactory::class)->fromSiteSettings($settings);

        $this->assertSame('qwen3:4b-instruct-2507-q4_K_M', $configuration->model);
        $this->assertStringContainsString('website', $configuration->systemPrompt);
        $this->assertSame('', $configuration->noAnswerText);
        $this->assertSame(500, $configuration->maximumQuestionLength);
        $this->assertSame(6, $configuration->maximumHistoryTurns);
        $this->assertSame(60, $configuration->timeout);
        $this->assertSame(10, $configuration->rateLimit);
        $this->assertSame(60, $configuration->rateLimitInterval);
    }

    #[Test]
    public function siteSetAddressesVisitorsFormally(): void
    {
        $settings = $this->get(SiteSettingsFactory::class)->composeSettings([], ['calien/solr-chatbot']);

        $configuration = $this->get(ChatConfigurationFactory::class)->fromSiteSettings($settings);

        $this->assertSame(AddressForm::Formal, $configuration->addressForm);
    }

    #[Test]
    public function siteChoosesTheInformalAddressForm(): void
    {
        $settings = $this->get(SiteSettingsFactory::class)->composeSettings([
            'solrChatbot' => [
                'addressForm' => 'informal',
            ],
        ], ['calien/solr-chatbot']);

        $configuration = $this->get(ChatConfigurationFactory::class)->fromSiteSettings($settings);

        $this->assertSame(AddressForm::Informal, $configuration->addressForm);
    }
}
