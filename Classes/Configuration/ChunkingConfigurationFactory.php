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
            pageSource: (string)$settings->get('solrChatbot.chunking.pageSource', 'renderedHtml'),
            colPos: $this->colPos($settings),
            typeFields: $this->typeFields($settings),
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

    /**
     * @return list<int>
     */
    private function colPos(SiteSettings $settings): array
    {
        $columns = [];
        foreach ($this->strings($settings, 'solrChatbot.chunking.colPos') as $column) {
            if (preg_match('/^-?[0-9]+$/', $column) !== 1) {
                throw new InvalidSiteSettingException(sprintf('Site setting solrChatbot.chunking.colPos "%s" is no column number.', $column), 1796951396);
            }
            $columns[] = (int)$column;
        }
        return $columns;
    }

    /**
     * @return array<string, list<string>>
     */
    private function typeFields(SiteSettings $settings): array
    {
        $typeFields = [];
        foreach ($this->strings($settings, 'solrChatbot.chunking.typeFields') as $entry) {
            [$type, $fields] = array_map(trim(...), explode(':', $entry, 2)) + [1 => ''];
            $fields = array_values(array_filter(array_map(trim(...), explode(',', $fields)), static fn(string $field): bool => $field !== ''));
            if ($type === '' || $fields === []) {
                throw new InvalidSiteSettingException(sprintf('Site setting solrChatbot.chunking.typeFields "%s" is not of the form CType:field,field.', $entry), 1796951397);
            }
            $typeFields[$type] = $fields;
        }
        return $typeFields;
    }

    /**
     * @return list<string> The trimmed, non-empty entries of a stringlist setting
     */
    private function strings(SiteSettings $settings, string $identifier): array
    {
        $value = $settings->get($identifier, []);
        $strings = [];
        foreach (is_array($value) ? $value : [] as $entry) {
            if (is_scalar($entry) && trim((string)$entry) !== '') {
                $strings[] = trim((string)$entry);
            }
        }
        return $strings;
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
