<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\ChunkSource;

use Calien\SolrChatbot\Domain\ChunkSourceContext;
use Calien\SolrChatbot\Exception\ChunkSourceUnavailableException;
use Calien\SolrChatbot\Indexing\ChunkExtractor;

/**
 * Reads the content elements from the HTML EXT:solr rendered for the page document.
 */
final readonly class RenderedHtmlSource implements ChunkSourceInterface
{
    public function __construct(
        private ChunkExtractor $extractor,
    ) {}

    public function identifier(): string
    {
        return 'renderedHtml';
    }

    public function texts(ChunkSourceContext $context): array
    {
        if ($context->renderedHtml === null) {
            throw new ChunkSourceUnavailableException(
                sprintf('No page HTML was captured for page %d in language %d.', $context->uid, $context->language->getLanguageId()),
                1796951154
            );
        }
        return $this->extractor->extract($context->renderedHtml, $context->chunking);
    }
}
