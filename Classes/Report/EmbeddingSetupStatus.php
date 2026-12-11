<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Report;

use Calien\SolrChatbot\Configuration\ChatbotConfigurationFactory;
use Calien\SolrChatbot\Configuration\ChatConfigurationFactory;
use Calien\SolrChatbot\Solr\SolrCoreResolver;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Status;
use TYPO3\CMS\Reports\StatusProviderInterface;

/**
 * Embedding setup checks of every site that uses the chatbot set, in the reports module.
 */
final readonly class EmbeddingSetupStatus implements StatusProviderInterface
{
    public function __construct(
        private SiteFinder $siteFinder,
        private ChatbotConfigurationFactory $configurationFactory,
        private ChatConfigurationFactory $chatConfigurationFactory,
        private SolrCoreResolver $solrCoreResolver,
        private EmbeddingSetupChecker $checker,
    ) {}

    public function getLabel(): string
    {
        return 'Solr Chatbot';
    }

    /**
     * @return list<Status>
     */
    public function getStatus(): array
    {
        $statuses = [];
        foreach ($this->siteFinder->getAllSites() as $site) {
            if (!$site->getSettings()->has('solrChatbot.ollama.url')) {
                continue;
            }
            $configuration = $this->configurationFactory->fromSiteSettings($site->getSettings());
            $chatModel = $this->chatConfigurationFactory->fromSiteSettings($site->getSettings())->model;
            foreach ($this->checker->check($configuration, $chatModel, $this->solrCoreResolver->forSite($site)) as $check) {
                $statuses[] = new Status(
                    sprintf('Site %s: %s', $site->getIdentifier(), $check->title),
                    $check->value,
                    $check->message,
                    $check->passed ? ContextualFeedbackSeverity::OK : ContextualFeedbackSeverity::ERROR
                );
            }
        }
        return $statuses;
    }
}
