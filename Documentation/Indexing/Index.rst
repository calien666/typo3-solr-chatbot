.. include:: /Includes.rst.txt

.. _indexing:

========
Indexing
========

The chatbot answers from chunks: pieces of a page or record, one or more per content element. They are written
while EXT:solr indexes the page or record, so EXT:solr's index queue keeps them up to date. There is no separate
queue.

The next section describes pages with the default source, the rendered page HTML. :ref:`indexing-sources` describes
the content element records as an alternative, :ref:`indexing-records` the records EXT:solr indexes.

What becomes a chunk
====================

*   The page is read as a visitor sees it, between EXT:solr's search markers `<!--TYPO3SEARCH_begin-->` and
    `<!--TYPO3SEARCH_end-->`, or the whole page when it has no markers.
*   An element whose :confval:`solrChatbot-chunking-elementAttribute` matches
    :confval:`solrChatbot-chunking-elementPattern` marks a content element. Scripts, styles, `noscript`, templates
    and SVG are ignored.
*   A matching element with content is a wrapper around its content element. An empty matching element is an
    anchor: its content element runs over the following siblings up to the next content element on the same level.
    fluid_styled_content renders a wrapper for elements with a frame and an anchor for the frame "none"; the default
    :confval:`solrChatbot-chunking-detection` handles both.
*   The headings of a content element and of the containers around it form the chunk title. A content element that
    holds nothing but a heading produces no chunk of its own.
*   Short content elements join the preceding chunk, long ones are split, see :ref:`configuration`.
*   Every chunk links to its content element: the page URL with `#<id>`. Only ids matching the pattern are used;
    without one, the chunk links to the page.
*   A chunk copies site, language, access and rootline from its page. It is only found where its page is found,
    and EXT:solr removes it together with the page.

.. _indexing-markup:

Markup without c-ids
====================

When a site package marks its content elements differently, set the attribute and the pattern, for example for
`<div class="ce ce-123">`:

..  code-block:: yaml
    :caption: config/sites/<site>/settings.yaml

    solrChatbot:
      chunking:
        elementAttribute: 'class'
        elementPattern: '/^ce-[0-9]+$/'

A page without a detected content element produces no chunks, unless
:confval:`solrChatbot-chunking-headingFallback` splits it at its headings.

The reports module shows, per site and Solr core, under :guilabel:`Solr Chatbot chunks` how many indexed pages have
no chunk, with up to five of their URLs. It informs when some pages have none, which is normal for pages with only a
plugin or images, and warns when at most a tenth of the pages have chunks: then the content elements of the site
package are not detected.

.. _indexing-sources:

Sources of page chunks
======================
The setting :confval:`solrChatbot-chunking-pageSource` decides where the text of the page chunks comes from:

..  list-table::
    :header-rows: 1

    *   -
        - Rendered page HTML (`renderedHtml`, default)
        - Content element records (`contentElements`)
    *   - Reads
        - The HTML EXT:solr renders for the page
        - The `tt_content` records of the page
    *   - Depends on the markup
        - Yes, see :ref:`indexing-markup`
        - No
    *   - Plugins, menus, TypoScript content
        - Included, as far as they render text inside the search markers
        - Not included
    *   - Fields read
        - Everything the templates show
        - Header, subheader, bodytext, table rows, bullet lists, and per type the fields of
          :confval:`solrChatbot-chunking-typeFields`
    *   - Link anchor
        - The id found in the markup
        - Always `#c<uid>`, as fluid_styled_content renders it

The content element records are read the way the frontend shows them to the visitors of each page document variant:
in the language of the document, with the translation's overlay in connected mode and the default language where
the language falls back to it; without hidden, scheduled or expired elements; and only with the elements the
frontend user groups of the variant may see. :confval:`solrChatbot-chunking-colPos` limits the columns. Children of
an EXT:container element follow their container, whose header starts their heading path.

..  code-block:: yaml
    :caption: config/sites/<site>/settings.yaml

    solrChatbot:
      chunking:
        pageSource: 'contentElements'
        colPos: ['0']
        typeFields: ['faq:question,answer']

Choose the content element records when the site package's markup cannot be detected reliably, or when only the
editorial content should reach the chatbot. Keep the rendered HTML when plugins or TypoScript render text the chatbot
should know.

.. _indexing-records:

Records
=======
Records with a detail page, such as news or events, are documents of their own in EXT:solr, indexed through their
own index queue configuration. They get chunks when that configuration has a `chatbot` block:

..  code-block:: typoscript

    plugin.tx_solr.index.queue.news.chatbot {
        source = recordFields
        fields = title, teaser, bodytext
        contentElementRelation = content_elements
        metadata = datetime, category_stringM
        dateField = datetime
    }

`source`
    The chunk source: `recordFields`, or the identifier of a source of another extension, see :ref:`developer`.
`fields`
    The fields of the record to read, in the language of the document. The first one is the chunk title.
`contentElementRelation`
    Optional. A field relating the record to content elements, such as `content_elements` of EXT:news. The related
    elements are read like :ref:`content element records <indexing-sources>` and get chunks of their own.
`metadata`
    Optional. Solr fields of the record document every chunk copies, for example a date or categories. Their names
    depend on the fields of the index queue configuration.
`dateField`
    Optional. The column of the record with the date of its content, a Unix timestamp or a `date` or `datetime`
    column: `datetime` for EXT:news, the start date for events. The chunks carry it for the recency boost and the
    dates in the prompt, see :ref:`configuration-retrieval-tuning`. Without it, the chunks of the record have no
    date. Page chunks always carry the "last updated" date of their page, else its last change of content.

A record without a `chatbot` block gets no chunks. Record chunks link to the URL of the record document, the detail
page; chunks of related content elements add `#c<uid>`. They copy type, uid, site, language and access of the record
document, so EXT:solr removes them together with the record.

Only records EXT:solr indexes can get chunks. A record type without an index queue configuration needs one first.

.. _indexing-overview:

Chunk overview
==============

The backend module :guilabel:`Apache Solr > Chatbot chunks` shows what was indexed for the chatbot. Select a page in
the page tree and a language in the docheader. The module only reads from Solr.

*   For the selected page, it lists every page document in the core of the language, one per combination of frontend
    user groups that sees different content, with its access value and its chunks: link anchor, heading path and
    number of characters.
*   A page document without chunks names the settings for content element detection, see :ref:`indexing-markup`.
*   For a site root page, it additionally counts per Solr core the page documents, the chunks and the page documents
    without chunks, and lists the page documents without chunks of the selected language.

The chunk status in the reports module links to this overview.

.. _indexing-good-to-know:

Good to know
============

*   The chatbot knows what the pages show, nothing else. Editors are responsible for the content, deadlines and
    figures on those pages; a change reaches the chatbot when EXT:solr indexes the page again.
*   A chunk is only found where its page is found. Visibility therefore depends on correct access settings
    (frontend user groups) on pages and content elements, which integrators and editors maintain.
*   Each language has its own chunks, built from that language version of the page. A page that is not translated,
    or whose translation is outdated, gives the chatbot nothing or outdated text in that language.
*   A record chunk is visible to the same visitors as the record document in the site search. EXT:solr derives the
    access of a record only from the record's own frontend user groups. The access of its detail page or storage
    folder does not apply: a news record without user groups is public in the chatbot, even when its detail page is
    restricted. Restrict the record itself.
*   The related content elements of a record only get chunks when they are visible to every visitor the record
    admits. A record of several user groups, or of "any login" and a group, is shown to a visitor of any one of
    them.

.. _indexing-reindex:

Reindexing
==========

Each indexing run of a page replaces all of its chunks. Reindex the site in the backend module
:guilabel:`Apache Solr > Index Queue`, or with EXT:solr's scheduler task, after:

*   installing the extension or adding the site set to a site,
*   changing a setting of :ref:`configuration`,
*   adding or changing the `chatbot` block of an index queue configuration,
*   changing the embedding model.

When chunking a page or record fails, or its chunk source is not registered, the TYPO3 log names the page or
record. EXT:solr still indexes the page or record itself.

Site search
===========

The site set adds one query filter to EXT:solr's search, so chunks never appear in search results, suggestions or
facet counts:

..  code-block:: typoscript

    plugin.tx_solr.search.query.filter.solrChatbotExcludeChunks = -isChatbotChunk_boolS:true

Keep it when you set :typoscript:`plugin.tx_solr.search.query.filter` yourself. A :sql:`sys_template` record with
:guilabel:`Clear setup` discards the TypoScript of all site sets, this filter included. Add the line to that
record in that case.
