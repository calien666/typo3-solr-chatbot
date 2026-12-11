<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Event;

use Calien\SolrChatbot\Domain\ChunkSourceContext;
use Calien\SolrChatbot\Domain\ContentElementText;

/**
 * Dispatched for every text a chunk source read, before the texts are sized into chunks. Replace the text to change
 * it, or set null to drop it, so it gets no chunk.
 */
final class ModifyContentElementTextEvent
{
    public function __construct(
        private ?ContentElementText $text,
        private readonly ChunkSourceContext $context,
    ) {}

    public function getText(): ?ContentElementText
    {
        return $this->text;
    }

    public function setText(?ContentElementText $text): void
    {
        $this->text = $text;
    }

    public function getContext(): ChunkSourceContext
    {
        return $this->context;
    }
}
