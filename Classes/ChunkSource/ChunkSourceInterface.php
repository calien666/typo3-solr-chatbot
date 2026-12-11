<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\ChunkSource;

use Calien\SolrChatbot\Domain\ChunkSourceContext;
use Calien\SolrChatbot\Domain\ContentElementText;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Reads the text a document's chunks are built from. Implement it in a service of your extension; it is registered
 * by its identifier, which pages select with the site setting `solrChatbot.chunking.pageSource` and records with
 * `plugin.tx_solr.index.queue.<name>.chatbot.source`.
 *
 * Throw ChunkSourceUnavailableException when the text cannot be read this time, so the document keeps its chunks.
 */
#[AutoconfigureTag('solr_chatbot.chunk_source')]
interface ChunkSourceInterface
{
    public function identifier(): string;

    /**
     * @return list<ContentElementText> One text per content element or record part, in reading order
     */
    public function texts(ChunkSourceContext $context): array;
}
