.. include:: /Includes.rst.txt

.. _frontend:

========
Frontend
========

Every page of a site with the chatbot shows a button in the lower right corner that opens the chat window. Visitors
type a question and read the answer while it is written, with links to the content it comes from.

Choose what the pages load
==========================

Set :confval:`solrChatbot-frontend-loadMode` in the site settings:

`widget`
    The chat window, ready to use. This is the default.

`client`
    Only the JavaScript client, for a chat window of your own, see :ref:`frontend-client`.

`none`
    No JavaScript of the chatbot. The chat endpoint still answers.

While :confval:`solrChatbot-enabled` is off, the pages load nothing.

The site set adds the JavaScript to the `PAGE` object named `page`. If your page object has another name, copy the
lines of `page.includeJSFooter.solrChatbotWidget` and `page.footerData.1796970000` from the TypoScript of the
site set.

Adapt the chat window
=====================

The texts come from :file:`EXT:solr_chatbot/Resources/Private/Language/widget.xlf`, in English and German. Override
them like any other label.

Colours, font and spacing are CSS custom properties of the element `solr-chatbot`; its pieces can be styled as parts:

.. code-block:: css

   solr-chatbot {
       --solr-chatbot-accent: #8a1538;
       --solr-chatbot-font: "Source Sans 3", sans-serif;
   }
   solr-chatbot::part(panel) {
       width: 32rem;
   }

The custom properties are `--solr-chatbot-accent`, `-accent-text`, `-background`, `-text`, `-muted`, `-border`,
`-error`, `-focus`, `-font`, `-spacing`, `-radius` and `-z-index`. The parts are `launcher`, `panel`, `header`,
`title`, `clear`, `close`, `messages`, `message`, `question`, `answer`, `sources`, `source`, `form`, `input`, `send`
and `stop`.

.. _frontend-client:

Build your own chat window
==========================

With `loadMode` set to `client`, the page loads :file:`ChatbotClient.js`. Import it and listen to its events:

.. code-block:: javascript

   const url = document.querySelector('script[src*="/JavaScript/ChatbotClient.js"]').src;
   const { ChatbotClient } = await import(url);
   const client = new ChatbotClient({ endpoint: '/_chatbot/ask', maximumHistoryTurns: 6 });

   client.addEventListener('token', (event) => answer.append(event.detail.text));
   client.addEventListener('sources', (event) => showSources(event.detail.sources));
   client.addEventListener('error', (event) => showError(event.detail.code, event.detail.retryAfter));
   await client.ask('How long is the notice period?');

`token`, `sources`, `done` and `error` carry the objects of the answer, see :ref:`chat`. Every question ends with
exactly one `done` or `error`. `cancel()` stops the running question and `clear()` forgets the conversation, which
the client keeps in the browser tab. Objects of an unknown type are skipped.

Good to know
============

*   Answers and source titles are shown as text. Render them with `textContent` in your own window as well.
*   The chat window can be used with the keyboard alone: Enter sends, Escape closes. Screen readers announce each
    answer once it is complete.
*   You are responsible for the contrast of the colours you set: at least 4.5:1 for text and 3:1 for controls.
*   The conversation stays in the browser tab until the visitor starts a new one or closes the tab. Nothing is
    stored on the server.
