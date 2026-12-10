.. include:: /Includes.rst.txt

.. _configuration:

=============
Configuration
=============

The settings are site settings of the site set `calien/solr-chatbot`. Set them in the site settings module or in
the :file:`settings.yaml` of the site:

..  code-block:: yaml
    :caption: config/sites/<site>/settings.yaml

    solrChatbot:
      enabled: true
      ollama:
        url: 'http://ollama:11434'
        embeddingModel: 'embeddinggemma'
      chunking:
        elementIdPattern: '/^c[0-9]+$/'
        minimumLength: 200
        maximumLength: 1500
        overlap: 150

After changing a setting of this page, reindex the site, see :ref:`indexing-reindex`.

General
=======

..  confval:: solrChatbot.enabled
    :name: solrChatbot-enabled
    :type: bool
    :default: `true`

    Write chunks for the pages of this site while EXT:solr indexes them. When switched off, the next indexing run
    of a page removes its chunks.

Ollama
======

..  confval:: solrChatbot.ollama.url
    :name: solrChatbot-ollama-url
    :type: URL
    :default: `http://localhost:11434`

    Base URL of the Ollama server, without `/v1`. Solr calls this URL to create vectors, so it must be reachable
    from the Solr server, not only from TYPO3. After changing it, run :ref:`the upload command <solr-ollama-upload>`
    again.

..  confval:: solrChatbot.ollama.embeddingModel
    :name: solrChatbot-ollama-embeddingModel
    :type: string
    :default: `embeddinggemma`

    Ollama model that turns chunks and visitor questions into vectors. Its vectors must have as many dimensions
    as the `vector` field of the Solr cores, see :ref:`solr-ollama-dimension`. After changing it, run
    :ref:`the upload command <solr-ollama-upload>` again and reindex the site.

Chunking
========

..  confval:: solrChatbot.chunking.elementIdPattern
    :name: solrChatbot-chunking-elementIdPattern
    :type: string
    :default: `/^c[0-9]+$/`

    Regular expression, with delimiters, for the `id` attribute of a content element. The default matches the
    `id="c123"` that fluid_styled_content renders. Site packages with other markup set their own pattern, see
    :ref:`indexing-markup`.

..  confval:: solrChatbot.chunking.minimumLength
    :name: solrChatbot-chunking-minimumLength
    :type: int
    :default: `200`

    Content elements with fewer characters join the preceding chunk of the page, as long as that chunk stays within
    the maximum length. At least 1 and less than the maximum length.

..  confval:: solrChatbot.chunking.maximumLength
    :name: solrChatbot-chunking-maximumLength
    :type: int
    :default: `1500`

    Content elements with more characters are split, first at their headings, then between paragraphs or words.

..  confval:: solrChatbot.chunking.overlap
    :name: solrChatbot-chunking-overlap
    :type: int
    :default: `150`

    Number of characters at the end of a part that the next part of the same content element repeats, so a split
    does not cut a statement off from its context. At least 0 and less than half the maximum length.
