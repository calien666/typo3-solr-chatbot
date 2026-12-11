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

The response has the content type `application/x-ndjson`: one JSON object per line, sent while the model writes.

.. code-block:: text

   {"type":"token","text":"Three "}
   {"type":"token","text":"months [1]."}
   {"type":"sources","sources":[{"id":1,"title":"Contracts","url":"https://example.org/contracts#c42"}]}
   {"type":"done"}

`token`
    A piece of the answer text. Join all pieces in order. The text is plain text, never HTML. `[1]` cites the
    source with the id 1.

`sources`
    The content elements the answer was written from, with their anchored URLs.

`error`
    The answer broke off. `code` is `retrieval_failed` when Solr could not be asked, `chat_model_failed` when the
    chat model failed or did not finish in time.

`done`
    Always the last line, exactly once.

When no content matches, the answer is the text of :confval:`solrChatbot-chat-noAnswerText`, with an empty source
list.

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

Ask from the command line
=========================

.. code-block:: bash

   vendor/bin/typo3 solr-chatbot:ask <site identifier> <language id> "How long is the notice period?"

The command answers as an anonymous visitor and prints the answer and its sources. It fails when the answer fails.

.. _chat-good-to-know:

Good to know
============

*   Answers are written by a language model from the content of the site. They can be incomplete or wrong. The
    linked pages are what counts; visitors see the sources of every answer to check them.
*   Questions and answers are not stored by the extension. Logs of the web server, of proxies and of Ollama are
    under the control of the operator.
*   When Ollama is down, the chatbot answers with an `error` event; the site search keeps working.
*   Every question keeps a PHP worker busy until the answer is complete. Plan PHP workers for the expected number
    of simultaneous questions, and keep the rate limit.
*   The reports module shows whether the chat model is installed in Ollama.
