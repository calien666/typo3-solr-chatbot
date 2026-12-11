<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\ChunkSource;

use Calien\SolrChatbot\Domain\ChunkSourceContext;
use Calien\SolrChatbot\Domain\ContentElementQuery;

/**
 * Reads the content element records of the page from the database, independent of the page markup: the elements
 * the visitors of the page document variant see, in its language.
 */
final readonly class ContentElementsSource implements ChunkSourceInterface
{
    public function __construct(
        private ContentElementReader $reader,
    ) {}

    public function identifier(): string
    {
        return 'contentElements';
    }

    public function texts(ChunkSourceContext $context): array
    {
        return $this->reader->read(new ContentElementQuery(
            language: $context->language,
            userGroups: $context->userGroups,
            parentField: 'pid',
            parentUid: $context->uid,
            colPos: $context->chunking->colPos,
            typeFields: $context->chunking->typeFields,
        ));
    }
}
