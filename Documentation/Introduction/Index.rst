.. include:: /Includes.rst.txt

.. _introduction:

============
Introduction
============

Solr Chatbot adds a chatbot to a TYPO3 website. Visitors ask a question and receive an answer that is based only on
the content of the site, with links to the content elements the answer comes from.

How it works
============

*  While EXT:solr indexes a page, the page is additionally split into chunks at content element boundaries. The
   chunks are stored in the same Solr core as the regular site search.
*  Solr's `language-models` module turns the chunk text into vectors with an Ollama embedding model.
*  A frontend endpoint finds matching chunks with a lexical and a vector query and lets an Ollama chat model
   answer. The answer is streamed to the browser.
*  A framework-free JavaScript client and an optional default widget show the chat in the browser.

Requirements
============

..  csv-table::
    :header: "Component", "Supported"
    :widths: 30, 70

    "TYPO3", "14.3 LTS"
    "EXT:solr (`apache-solr-for-typo3/solr`)", "^14.0"
    "Apache Solr", "10.0.x with the `language-models` module enabled"
    "Ollama", "Current release"
    "Installation modes", "Composer mode and classic mode"

.. note::
   Solr 10.1 is not supported.

Status
======

The extension is under development. The manual grows with each feature that is released.
