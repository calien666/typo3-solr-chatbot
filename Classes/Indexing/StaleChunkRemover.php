<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Indexing;

use Calien\SolrChatbot\Domain\SolrCore;
use Calien\SolrChatbot\Solr\SolrUpdateClient;

/**
 * Removes the chunks of one page document from a core, so content elements deleted since the last indexing run of
 * that page document leave no chunk behind. EXT:solr writes one page document per language and combination of
 * frontend user groups; the chunks of the other page documents of the page stay.
 */
final readonly class StaleChunkRemover
{
    public function __construct(
        private SolrUpdateClient $updateClient,
    ) {}

    public function remove(SolrCore $core, string $pageDocumentId): void
    {
        $this->updateClient->update($core, [
            'delete' => [
                'query' => sprintf('isChatbotChunk_boolS:true AND chunkPageDocument_stringS:"%s"', addcslashes($pageDocumentId, '"\\')),
            ],
        ]);
    }
}
