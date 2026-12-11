<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\ChunkSource;

use Calien\SolrChatbot\Exception\DuplicateChunkSourceException;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * All registered chunk sources by identifier.
 */
final readonly class ChunkSourceRegistry
{
    /**
     * @var array<string, ChunkSourceInterface>
     */
    private array $sources;

    /**
     * @param iterable<ChunkSourceInterface> $sources
     */
    public function __construct(
        #[AutowireIterator('solr_chatbot.chunk_source')]
        iterable $sources,
    ) {
        $byIdentifier = [];
        foreach ($sources as $source) {
            $identifier = $source->identifier();
            if (isset($byIdentifier[$identifier])) {
                throw new DuplicateChunkSourceException(sprintf('Chunk source "%s" is registered twice.', $identifier), 1796951153);
            }
            $byIdentifier[$identifier] = $source;
        }
        $this->sources = $byIdentifier;
    }

    public function get(string $identifier): ?ChunkSourceInterface
    {
        return $this->sources[$identifier] ?? null;
    }

    /**
     * @return list<string>
     */
    public function identifiers(): array
    {
        return array_keys($this->sources);
    }
}
