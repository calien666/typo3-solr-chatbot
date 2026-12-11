.. include:: /Includes.rst.txt

.. _chat:

=============
Chat endpoint
=============

Every site with the chatbot answers questions at `<language base>/_chatbot/ask`, for example
`https://example.org/de/_chatbot/ask` for German. The answer uses the content of that site and language that the
visitor may see, and lists the content elements it comes from.

Ask a question
==============

Send a `POST` request with a JSON body:

.. code-block:: json

   {
       "question": "And how much does it cost?",
       "history": [
           {"role": "user", "content": "How long is the notice period?"},
           {"role": "assistant", "content": "Three months [1]."}
       ]
   }

`history` is optional. It holds the earlier questions and answers of the conversation, oldest first; the server
stores nothing. With a history, the chat model first turns the question into one that stands on its own, so a
follow-up such as "And how much does it cost?" finds the right content.

The answer
==========

The response has the content type `application/x-ndjson`: one JSON object per line, sent while the answer is found
and written.

.. code-block:: text

   {"type":"status","code":"searching"}
   {"type":"status","code":"writing"}
   {"type":"token","text":"Three "}
   {"type":"token","text":"months [1]."}
   {"type":"sources","sources":[{"id":1,"title":"Contracts","url":"https://example.org/contracts#c42"}]}
   {"type":"notice","text":"The linked pages are binding. Please check dates, deadlines and fees there."}
   {"type":"done"}

`status`
    What the endpoint is doing before the first token: `searching` while it searches the content of the site,
    `writing` while it waits for the chat model. Show it until the first `token` arrives and ignore codes you do not
    know. Without matching content there is no `writing`, as the chat model is not asked.

`token`
    A piece of the answer text. Join all pieces in order. The text is plain text, never HTML. `[1]` cites the
    source with the id 1.

`sources`
    The sources the answer cites, with their anchored URLs, in ascending order. `id` is the number of the citation,
    so `[2]` is the source with the id 2, even when source 1 is not listed. Empty when the answer cites nothing.

`notice`
    Sent after `sources` when the answer cites sources: the text of
    :confval:`solrChatbot-chat-noticeText`. Show it with the answer.

`error`
    The answer broke off. `code` is `retrieval_failed` when Solr could not be asked, `chat_model_failed` when the
    chat model failed or did not finish in time.

`done`
    Always the last line, exactly once.

When no content matches, the answer is the text of :confval:`solrChatbot-chat-noAnswerText`, with an empty source
list and no notice. When the content found does not answer the question, the chat model is told to reply with the
same text, and the answer gets an empty source list and no notice as well. Ignore lines of types you do not know;
new types may be added.

Rejected requests
=================

These responses are JSON objects with an `error` code, sent before any answer:

=====  ======================  ===============================================================================
Code   `error`                 Reason
=====  ======================  ===============================================================================
400    `invalid_request`       No JSON object, empty or too long question, invalid or too long history
404    `not_found`             The chatbot is disabled for the site
405    `method_not_allowed`    Not a `POST` request
429    `rate_limited`          Too many questions from this address; `Retry-After` gives the seconds to wait
503    `not_indexed`           The language has no Solr core
503    `busy`                  All answer slots of the site are taken; `Retry-After` gives the seconds to wait
=====  ======================  ===============================================================================

Streaming through proxies
=========================

The extension sends every line as soon as it is written and sets `X-Accel-Buffering: no`, which nginx honours.
Other proxies and web servers in front of PHP must not buffer or compress the path `/_chatbot/ask`, or the answer
arrives in one piece at the end:

*   Apache with PHP-FPM through `mod_proxy_fcgi`: define the FastCGI worker with `flushpackets=on`, with the same
    URL as the `SetHandler`:

    .. code-block:: apache

       <Proxy "fcgi://php-fpm:9000" flushpackets=on>
       </Proxy>
       <FilesMatch "\.php$">
           SetHandler "proxy:fcgi://php-fpm:9000"
       </FilesMatch>

*   Disable output compression (`mod_deflate`, `gzip on`) for the path.
*   A CDN in front of the site must pass the response through unbuffered, or bypass the path.

.. _chat-peak-load:

Peak load
=========

At peak times, such as the start of a semester, many visitors ask at the same time. The site writes at most
:confval:`solrChatbot-concurrency-maximumAnswers` answers at once; further questions are rejected at once as `busy`
and hold neither a PHP worker nor Ollama.

*   Ollama writes as many answers of a model at once as its setting `OLLAMA_NUM_PARALLEL` allows; further requests
    wait and may run into :confval:`solrChatbot-chat-timeout`. Set the maximum answers to at most that number,
    summed over all sites sharing the Ollama server. Every parallel request needs its own memory on the GPU.
*   Embeddings for indexing and for questions run on the same Ollama server. Schedule full reindexing outside peak
    times.
*   Plan at least as many PHP workers as answers on top of the ones the pages need.
*   With several web servers the limit can be exceeded for a moment, because the lock protecting the answer slots
    is local to each server.

Ask from the command line
=========================

.. code-block:: bash

   vendor/bin/typo3 solr-chatbot:ask <site identifier> <language id> "How long is the notice period?"

The command answers as an anonymous visitor and prints the answer, its sources and the notice. It fails when the
answer fails.

With `-v` it first lists the retrieved chunks with their rank after fusion, their lexical and vector rank, score,
date, title and URL. Use it to see why a question gets the sources it gets before you change the settings in
:ref:`configuration-retrieval-tuning`:

.. code-block:: bash

   vendor/bin/typo3 solr-chatbot:ask -v <site identifier> <language id> "What is new on the website?"

.. _chat-good-to-know:

Good to know
============

*   Answers are written by a language model from the content of the site. They can be incomplete or wrong. The
    linked pages are what counts; visitors see the sources of every answer to check them, and every answer with
    sources carries the notice that the linked pages are binding. The model is told to copy dates, deadlines and
    fees verbatim and to cite their source.
*   The model is told to address visitors formally or informally, as :confval:`solrChatbot-addressForm` says. Like
    every instruction to a language model, it is followed in most answers, not guaranteed in all.
*   Questions and answers are not stored by the extension. Logs of the web server, of proxies and of Ollama are
    under the control of the operator.
*   When Ollama is down, the chatbot answers with an `error` event; the site search keeps working.
*   Every question keeps a PHP worker busy until the answer is complete, see :ref:`chat-peak-load`.
*   The reports module shows whether the chat model is installed in Ollama.
