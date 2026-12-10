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
*   Every element whose `id` matches :confval:`solrChatbot-chunking-elementIdPattern` is a content element.
    Scripts, styles, `noscript`, templates and SVG are ignored.
*   The headings of a content element and of the containers around it form the chunk title. A content element that
    holds nothing but a heading produces no chunk of its own.
*   Short content elements join the preceding chunk, long ones are split, see :ref:`configuration`.
*   Every chunk links to its content element: the page URL with `#<id>`.
*   A chunk copies site, language, access and rootline from its page. It is only found where its page is found,
    and EXT:solr removes it together with the page.

.. _indexing-markup:

Markup without c-ids
====================

fluid_styled_content renders `<div id="c123">` around every content element. When a site package renders other
ids, set the pattern to them:

..  code-block:: yaml
    :caption: config/sites/<site>/settings.yaml

    solrChatbot:
      chunking:
        elementIdPattern: '/^content-[0-9]+$/'

A page without a matching element produces no chunks. The reports module lists, per site and Solr core, under
:guilabel:`Solr Chatbot chunks` how many indexed pages have no chunk, with up to five of their URLs. A warning
there usually means that the pattern does not match the markup of the site.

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
