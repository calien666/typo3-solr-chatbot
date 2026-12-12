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
            queryFields: (string)preg_replace('/\s+/', ' ', trim((string)$settings->get('solrChatbot.retrieval.queryFields', 'title content'))),
            minimumMatch: trim((string)$settings->get('solrChatbot.retrieval.minimumMatch', '')),
            typeBoosts: $this->typeBoosts($settings->get('solrChatbot.retrieval.typeBoosts', [])),
            recencyWeight: (float)$this->number($settings, 'solrChatbot.retrieval.recencyWeight', 0.0),
            recencyHalfLife: (int)$this->number($settings, 'solrChatbot.retrieval.recencyHalfLife', 365),
        );
        $this->validate($configuration);
        $this->validateQuery($configuration);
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

    private function number(SiteSettings $settings, string $identifier, int|float $default): int|float|string
    {
        return $settings->has($identifier) ? $this->require($settings, $identifier) : $default;
    }

    /**
     * @return array<string, float>
     */
    private function typeBoosts(mixed $entries): array
    {
        $boosts = [];
        foreach (is_array($entries) ? $entries : [] as $entry) {
            $entry = is_scalar($entry) ? (string)$entry : '';
            if (preg_match('/^\s*([a-zA-Z0-9_]+)\s*:\s*([0-9]+(?:\.[0-9]+)?)\s*$/', $entry, $match) !== 1 || (float)$match[2] <= 0) {
                throw new InvalidSiteSettingException(sprintf('The type boost "%s" is not of the form <type>:<factor above 0>.', $entry), 1797031675);
            }
            $boosts[$match[1]] = (float)$match[2];
        }
        return $boosts;
    }

    private function validateQuery(RetrievalConfiguration $configuration): void
    {
        if (preg_match('/^[a-zA-Z0-9_]+(\^[0-9]+(\.[0-9]+)?)?( [a-zA-Z0-9_]+(\^[0-9]+(\.[0-9]+)?)?)*$/', $configuration->queryFields) !== 1) {
            throw new InvalidSiteSettingException(sprintf('The query fields "%s" are no list of fields with optional ^weight.', $configuration->queryFields), 1797031673);
        }
        $value = '-?[0-9]+%?';
        if (preg_match('/^(|' . $value . '|[0-9]+<' . $value . '( [0-9]+<' . $value . ')*)$/', $configuration->minimumMatch) !== 1) {
            throw new InvalidSiteSettingException(sprintf('The minimum match "%s" is no Solr mm value such as 2, -1, 75%% or 2<-1 5<75%%.', $configuration->minimumMatch), 1797031674);
        }
        if ($configuration->recencyWeight < 0 || $configuration->recencyWeight > 1) {
            throw new InvalidSiteSettingException(sprintf('The recency weight %f must be between 0 and 1.', $configuration->recencyWeight), 1797031676);
        }
        if ($configuration->recencyWeight > 0 && $configuration->recencyHalfLife < 1) {
            throw new InvalidSiteSettingException(sprintf('The recency half-life %d must be at least 1 day.', $configuration->recencyHalfLife), 1797031678);
        }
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
