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
      ollama:
        url: 'http://ollama:11434'
        embeddingModel: 'embeddinggemma'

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
