.. include:: /Includes.rst.txt

.. _developer:

=========
Developer
=========

Extensions can feed the chatbot with text of their own: a chunk source for a record type, and two events to change
the texts and chunk documents of any source.

.. _developer-chunk-source:

Writing a chunk source
======================

A chunk source reads the text the chunks of a page or record document are built from. Implement
:php:`\Calien\SolrChatbot\ChunkSource\ChunkSourceInterface` in a service of your extension. The interface carries
the service tag, so a service with autoconfiguration is registered by its identifier:

..  code-block:: php
    :caption: EXT:my_products/Classes/Chatbot/ProductSource.php

    <?php

    declare(strict_types=1);

    namespace MyVendor\MyProducts\Chatbot;

    use Calien\SolrChatbot\ChunkSource\ChunkSourceInterface;
    use Calien\SolrChatbot\Domain\ChunkSourceContext;
    use Calien\SolrChatbot\Domain\ContentElementText;
    use Calien\SolrChatbot\Domain\TextBlock;
    use MyVendor\MyProducts\Domain\ProductFeatureReader;

    final readonly class ProductSource implements ChunkSourceInterface
    {
        public function __construct(
            private ProductFeatureReader $features,
        ) {}

        public function identifier(): string
        {
            return 'productDetails';
        }

        public function texts(ChunkSourceContext $context): array
        {
            $texts = [];
            $features = $this->features->forProduct($context->uid, $context->language->getLanguageId());
            foreach ($features as $feature) {
                $texts[] = new ContentElementText(
                    anchor: 'feature-' . $feature->uid,
                    headingPath: [$feature->productName, $feature->title],
                    blocks: [
                        new TextBlock($feature->title, true),
                        new TextBlock($feature->description, false),
                    ],
                );
            }
            return $texts;
        }
    }

Select it in the `chatbot` block of the record type's index queue configuration, see :ref:`indexing-records`:

..  code-block:: typoscript

    plugin.tx_solr.index.queue.products.chatbot.source = productDetails

Return one :php:`ContentElementText` per part a visitor would link to, in reading order. The extension sizes the
texts into chunks, builds the chunk documents and links each chunk to the URL of the document with `#<anchor>`; an
empty anchor links to the document itself. A heading block (:php:`TextBlock` with `true`) lets long texts be split
at it.

The :php:`ChunkSourceContext` holds what the source needs:

`site`, `language`
    The site and the language of the document.
`table`, `uid`
    The table of the index queue item, `pages` for a page, and the uid of the page or record in the default language.
`document`
    The page or record document after EXT:solr's field processing.
`userGroups`
    For a page, the frontend user groups of the page document variant. For a record, the groups of its access, any
    one of which admits a visitor. Use them to leave out what those visitors may not see.
`chunking`
    The chunking settings of the site.
`mapping`
    The `chatbot` block of a record's index queue configuration, `null` for pages.
`renderedHtml`
    The HTML EXT:solr rendered for a page, `null` for records.

Throw :php:`\Calien\SolrChatbot\Exception\ChunkSourceUnavailableException` when the text cannot be read this time,
for example because a service is down. The document then keeps its chunks, and the TYPO3 log names it. Any other
exception removes nothing either; it is logged as an error.

.. _developer-events:

Events
======

.. _developer-event-modify-text:

ModifyContentElementTextEvent
-----------------------------

Dispatched for every text a source read, before the texts are sized into chunks. Replace the text to change it, or
set :php:`null` to drop it:

..  code-block:: php
    :caption: EXT:my_site/Classes/Chatbot/SkipCookieNotice.php

    <?php

    declare(strict_types=1);

    namespace MyVendor\MySite\Chatbot;

    use Calien\SolrChatbot\Event\ModifyContentElementTextEvent;
    use TYPO3\CMS\Core\Attribute\AsEventListener;

    #[AsEventListener('my-site/chatbot-skip-cookie-notice')]
    final readonly class SkipCookieNotice
    {
        public function __invoke(ModifyContentElementTextEvent $event): void
        {
            if (in_array('Cookie settings', $event->getText()?->headingPath ?? [], true)) {
                $event->setText(null);
            }
        }
    }

:php:`getContext()` returns the :php:`ChunkSourceContext` of the document.

.. _developer-event-after-documents:

AfterChunkDocumentsCreatedEvent
-------------------------------

Dispatched with the chunk documents of a page or record before they are written to Solr. Add fields, for example
for retrieval filters, or replace the list. Keep the fields the documents copied from their page or record; EXT:solr's
garbage collection and the chatbot's access filters rely on them.

..  code-block:: php
    :caption: EXT:my_products/Classes/Chatbot/AddProductGroup.php

    <?php

    declare(strict_types=1);

    namespace MyVendor\MyProducts\Chatbot;

    use Calien\SolrChatbot\Event\AfterChunkDocumentsCreatedEvent;
    use TYPO3\CMS\Core\Attribute\AsEventListener;

    #[AsEventListener('my-products/chatbot-product-group')]
    final readonly class AddProductGroup
    {
        public function __invoke(AfterChunkDocumentsCreatedEvent $event): void
        {
            $context = $event->getContext();
            if ($context->table !== 'tx_myproducts_product') {
                return;
            }
            foreach ($event->getDocuments() as $document) {
                $document->setField('productGroup_stringS', (string)($context->document['productGroup_stringS'] ?? ''));
            }
        }
    }
