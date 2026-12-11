<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Configuration;

use ApacheSolrForTypo3\Solr\IndexQueue\Item;
use Calien\SolrChatbot\Domain\RecordChunkMapping;
use Calien\SolrChatbot\Exception\InvalidRecordChunkMappingException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;

/**
 * The only place that reads the record mappings, `plugin.tx_solr.index.queue.<name>.chatbot` next to the index
 * queue configuration of the record type.
 */
#[Autoconfigure(public: true)]
final class RecordChunkMappingFactory
{
    /**
     * The mapping of the index queue configuration of the item, read from the TypoScript of the item's site.
     */
    public function forItem(Item $item): ?RecordChunkMapping
    {
        $name = $item->getIndexingConfigurationName();
        $configuration = $item->getSite()?->getSolrConfiguration()->getIndexQueueConfigurationByName($name) ?? [];
        return $this->fromIndexQueueConfiguration($configuration, $name);
    }

    /**
     * @param array<string, mixed> $configuration The index queue configuration, `plugin.tx_solr.index.queue.<name>.`
     * @param string $name The name of the index queue configuration
     */
    public function fromIndexQueueConfiguration(array $configuration, string $name): ?RecordChunkMapping
    {
        $chatbot = $configuration['chatbot.'] ?? null;
        if (!is_array($chatbot)) {
            return null;
        }
        $source = trim((string)($chatbot['source'] ?? ''));
        if ($source === '') {
            throw new InvalidRecordChunkMappingException(sprintf('plugin.tx_solr.index.queue.%s.chatbot.source is missing.', $name), 1796951720);
        }
        $dateField = trim((string)($chatbot['dateField'] ?? ''));
        if ($dateField !== '' && preg_match('/^[a-zA-Z0-9_]+$/', $dateField) !== 1) {
            throw new InvalidRecordChunkMappingException(sprintf('plugin.tx_solr.index.queue.%s.chatbot.dateField "%s" is no column name.', $name, $dateField), 1797031641);
        }
        return new RecordChunkMapping(
            source: $source,
            table: trim((string)($configuration['type'] ?? '')) ?: $name,
            fields: $this->list($chatbot['fields'] ?? ''),
            contentElementRelation: trim((string)($chatbot['contentElementRelation'] ?? '')),
            metadata: $this->list($chatbot['metadata'] ?? ''),
            dateField: $dateField,
        );
    }

    /**
     * @return list<string>
     */
    private function list(mixed $value): array
    {
        $items = [];
        foreach (explode(',', is_scalar($value) ? (string)$value : '') as $item) {
            if (trim($item) !== '') {
                $items[] = trim($item);
            }
        }
        return $items;
    }
}
