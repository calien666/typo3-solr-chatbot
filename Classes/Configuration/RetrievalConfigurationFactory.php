<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Configuration;

use Calien\SolrChatbot\Domain\RetrievalConfiguration;
use Calien\SolrChatbot\Exception\InvalidSiteSettingException;
use Calien\SolrChatbot\Exception\MissingSiteSettingException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;

/**
 * The only place that reads the retrieval settings of a site. Pass `$site->getSettings()`.
 */
#[Autoconfigure(public: true)]
final class RetrievalConfigurationFactory
{
    public function fromSiteSettings(SiteSettings $settings): RetrievalConfiguration
    {
        $configuration = new RetrievalConfiguration(
            resultCount: (int)$this->require($settings, 'solrChatbot.retrieval.resultCount'),
            minimumScore: (float)$this->require($settings, 'solrChatbot.retrieval.minimumScore'),
            rankConstant: (int)$this->require($settings, 'solrChatbot.retrieval.rankConstant'),
            vectorTopK: (int)$this->require($settings, 'solrChatbot.retrieval.vectorTopK'),
        );
        $this->validate($configuration);
        return $configuration;
    }

    private function require(SiteSettings $settings, string $identifier): int|float|string
    {
        $value = $settings->get($identifier);
        if (!is_int($value) && !is_float($value) && (!is_string($value) || !is_numeric($value))) {
            throw new MissingSiteSettingException(sprintf('Site setting %s is missing or not a number.', $identifier), 1796944133);
        }
        return $value;
    }

    private function validate(RetrievalConfiguration $configuration): void
    {
        if ($configuration->resultCount < 1 || $configuration->vectorTopK < $configuration->resultCount) {
            throw new InvalidSiteSettingException(
                sprintf('The result count %d must be at least 1 and not above the vector topK %d.', $configuration->resultCount, $configuration->vectorTopK),
                1796944134
            );
        }
        if ($configuration->rankConstant < 1) {
            throw new InvalidSiteSettingException(sprintf('The rank constant %d must be at least 1.', $configuration->rankConstant), 1796944135);
        }
        if ($configuration->minimumScore < 0) {
            throw new InvalidSiteSettingException(sprintf('The minimum score %f must not be negative.', $configuration->minimumScore), 1796944136);
        }
    }
}
