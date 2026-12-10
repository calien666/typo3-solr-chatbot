<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Solr;

use Calien\SolrChatbot\Domain\SolrCore;
use Solarium\QueryType\Update\Query\Document;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;

/**
 * Writes documents of this extension through Solr's textToVector update chain, so Solr embeds their
 * vectorContent. Get the core from SolrCoreResolver; it carries EXT:solr's write connection.
 */
#[Autoconfigure(public: true)]
final readonly class VectorDocumentWriter
{
    public function __construct(
        private SolrUpdateClient $updateClient,
    ) {}

    /**
     * @param list<Document> $documents
     */
    public function write(SolrCore $core, array $documents): void
    {
        $fields = [];
        foreach ($documents as $document) {
            $fields[] = $document->getFields();
        }
        $this->updateClient->update($core, $fields, [
            'update.chain' => 'textToVector',
        ]);
    }
}
