.. include:: /Includes.rst.txt

.. _solr-ollama:

=====================
Solr and Ollama setup
=====================

Solr creates the vectors of the chatbot itself, through its `language-models` module, and asks Ollama for them.
Set it up once per site, and again whenever the Ollama URL or the embedding model changes.

Enable the language-models module
=================================

The :file:`solr.xml` shipped with EXT:solr already loads the module. If your Solr server uses its own
:file:`solr.xml`, add `language-models` to its modules, for example with the environment variable
`SOLR_MODULES=language-models`. The chatbot supports Solr 10.0.x only.

.. _solr-ollama-dimension:

Choose an embedding model
=========================

Pull the model in Ollama:

..  code-block:: bash

    ollama pull embeddinggemma

The vectors of the model must have as many dimensions as the `vector` field of the Solr cores. EXT:solr's
configset reads them from the Java system property `solr.vector.dimension`, default 768, which fits
`embeddinggemma`. For a model with another dimension, set the property (in EXT:solr's Docker image: the
environment variable `SOLR_VECTOR_DIMENSION`) and recreate the cores.

.. _solr-ollama-upload:

Upload the model
================

..  code-block:: bash

    vendor/bin/typo3 solr-chatbot:model:upload <site identifier>

The command uploads the model to the Solr cores of all languages of the site and reloads them. An existing
model is replaced; the command then asks for a full reindex, because vectors of different models cannot be
compared. It fails and names the core when a core has no model store, usually because the module is not
enabled.

Check the setup
===============

The reports module shows a section "Solr Chatbot" with these checks for every site using the site set:

*  Solr version of each core is 10.0.x.
*  Ollama answers at the configured URL.
*  The embedding model is installed in Ollama.
*  The chat model is installed in Ollama.
*  The embedding dimension matches the `vector` field of each core.

Reindex
=======

Reindex the site with EXT:solr's index queue. Only the chunks of the chatbot get vectors; the regular site
search keeps its configured query type. See :ref:`indexing-reindex`.

.. _solr-ollama-good-to-know:

Good to know
============

*   The operator chooses the embedding model and where Ollama runs. The extension only sends text to the
    configured URL, through Solr.
*   Ollama runs without a GPU. Measured on a CPU-only machine with `embeddinggemma`, embedding takes about 0.1
    seconds per chunk: a site with 1,000 pages and 10 chunks each needs about 18 minutes of embedding for a full
    reindex. Each chunk adds about 3 KB of vector to the index; plan free memory of about the size of all vectors,
    so vector queries stay fast.
*   When Ollama is down while a page is indexed, the page loses its chunks until it is indexed again, and the
    TYPO3 log names the page. EXT:solr still indexes the page itself, so the site search keeps working.
*   Switching the embedding model means uploading it again and reindexing the whole site, because vectors of
    different models cannot be compared. A model with another dimension also needs new Solr cores, see
    :ref:`solr-ollama-dimension`.
