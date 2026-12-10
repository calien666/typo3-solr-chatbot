<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Configuration;

use Calien\SolrChatbot\Domain\ChunkingConfiguration;
use Calien\SolrChatbot\Domain\ContentElementDetection;
use Calien\SolrChatbot\Exception\InvalidSiteSettingException;
use Calien\SolrChatbot\Exception\MissingSiteSettingException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;

/**
 * The only place that reads the chunking settings of a site. Pass `$site->getSettings()`.
 */
#[Autoconfigure(public: true)]
final class ChunkingConfigurationFactory
{
    public function fromSiteSettings(SiteSettings $settings): ChunkingConfiguration
    {
        $configuration = new ChunkingConfiguration(
            enabled: (bool)$settings->get('solrChatbot.enabled', false),
            detection: $this->detection($settings),
            elementAttribute: (string)$this->require($settings, 'solrChatbot.chunking.elementAttribute'),
            elementPattern: (string)$this->require($settings, 'solrChatbot.chunking.elementPattern'),
            headingFallback: (bool)$settings->get('solrChatbot.chunking.headingFallback', false),
            minimumLength: (int)$this->require($settings, 'solrChatbot.chunking.minimumLength'),
            maximumLength: (int)$this->require($settings, 'solrChatbot.chunking.maximumLength'),
            overlap: (int)$this->require($settings, 'solrChatbot.chunking.overlap'),
        );
        $this->validate($configuration);
        return $configuration;
    }

    private function detection(SiteSettings $settings): ContentElementDetection
    {
        $value = (string)$this->require($settings, 'solrChatbot.chunking.detection');
        return ContentElementDetection::tryFrom($value) ?? throw new InvalidSiteSettingException(
            sprintf('Site setting solrChatbot.chunking.detection "%s" is none of auto, wrapper and anchor.', $value),
            1796945395
        );
    }

    private function require(SiteSettings $settings, string $identifier): string|int
    {
        $value = $settings->get($identifier);
        if (!is_int($value) && (!is_string($value) || trim($value) === '')) {
            throw new MissingSiteSettingException(sprintf('Site setting %s is missing or empty.', $identifier), 1796941463);
        }
        return $value;
    }

    private function validate(ChunkingConfiguration $configuration): void
    {
        if (!in_array($configuration->elementAttribute, ['id', 'class'], true) && preg_match('/^data-[a-z0-9_.-]+$/', $configuration->elementAttribute) !== 1) {
            throw new InvalidSiteSettingException(
                sprintf('Site setting solrChatbot.chunking.elementAttribute "%s" is neither id, class nor a data-* attribute.', $configuration->elementAttribute),
                1796945396
            );
        }
        if (@preg_match($configuration->elementPattern, '') === false) {
            throw new InvalidSiteSettingException(
                sprintf('Site setting solrChatbot.chunking.elementPattern "%s" is no valid regular expression.', $configuration->elementPattern),
                1796941464
            );
        }
        if ($configuration->minimumLength < 1 || $configuration->minimumLength >= $configuration->maximumLength) {
            throw new InvalidSiteSettingException(
                sprintf('The minimum chunk length %d must be at least 1 and below the maximum length %d.', $configuration->minimumLength, $configuration->maximumLength),
                1796941467
            );
        }
        if ($configuration->overlap < 0 || $configuration->overlap * 2 >= $configuration->maximumLength) {
            throw new InvalidSiteSettingException(
                sprintf('The chunk overlap %d must be at least 0 and below half of the maximum length %d.', $configuration->overlap, $configuration->maximumLength),
                1796941468
            );
        }
    }
}
