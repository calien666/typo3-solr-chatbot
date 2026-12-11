.. include:: /Includes.rst.txt

.. _indexing:

========
Indexing
========

The chatbot answers from chunks: pieces of a page, one or more per content element. They are written while
EXT:solr indexes the page, so EXT:solr's index queue keeps them up to date. There is no separate queue.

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

.. _indexing-reindex:

Reindexing
==========

Each indexing run of a page replaces all of its chunks. Reindex the site in the backend module
:guilabel:`Apache Solr > Index Queue`, or with EXT:solr's scheduler task, after:

*   installing the extension or adding the site set to a site,
*   changing a setting of :ref:`configuration`,
*   changing the embedding model.

When chunking a page fails, the TYPO3 log names the page uid. EXT:solr still indexes the page itself.

Site search
===========

The site set adds one query filter to EXT:solr's search, so chunks never appear in search results, suggestions or
facet counts:

..  code-block:: typoscript

    plugin.tx_solr.search.query.filter.solrChatbotExcludeChunks = -isChatbotChunk_boolS:true

Keep it when you set :typoscript:`plugin.tx_solr.search.query.filter` yourself. A :sql:`sys_template` record with
:guilabel:`Clear setup` discards the TypoScript of all site sets, this filter included. Add the line to that
record in that case.
