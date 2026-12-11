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

The texts come from :file:`EXT:solr_chatbot/Resources/Private/Language/widget.xlf`, in English and German, in the
form of address of :confval:`solrChatbot-addressForm`. Override them like any other label; with the informal form,
the labels `widget.input`, `widget.error`, `widget.rateLimited` and `widget.busy` are read with `.informal` appended.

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
`-error`, `-focus`, `-font`, `-spacing`, `-radius`, `-z-index`, `-spinner-size` and `-spinner-color`. The parts are
`launcher`, `panel`, `header`, `title`, `clear`, `close`, `messages`, `message`, `question`, `answer`, `status`,
`spinner`, `status-text`, `sources`, `source`, `notice`, `form`, `input`, `send` and `stop`.

Until the first words of an answer arrive, the answer shows what the site is doing: "Searching the website …", then
"Writing the answer …", next to a spinner. To replace the spinner, style `solr-chatbot::part(spinner)`; to remove it,
set `display: none` there. The message list keeps the latest question in view while its answer is written.

.. _frontend-accessibility:

Accessibility
=============

The chat window targets WCAG 2.2 level AA, which covers BITV 2.0 and EN 301 549. Use this for your accessibility
statement:

*   It can be used with the keyboard alone. Focus moves into the question field when it opens and back to the button
    when it closes; moving focus to the page closes it, so it never hides the focused element.
*   Screen readers announce each step, "Searching the website …" and "Writing the answer …", once, and the complete
    answer, with its notice, when it is finished.
*   It reflows at 400 % zoom without horizontal scrolling, all controls are at least 24 by 24 CSS pixels and nothing
    needs dragging. The only motion is the spinner next to the step while an answer is found; it stops with the first
    words of the answer or with the stop button, and stands still when the system asks for reduced motion.
*   After an error the question stays in the field. All texts are in the language of the page.
*   Every change of the extension is checked with an automated axe-core scan for all WCAG 2.0 to 2.2 A and AA rules
    and with tests for each point above.

This holds for the default colours and texts. If you change colours, the font or the size of parts, checking them is
up to you, see :ref:`frontend-good-to-know`.

.. _frontend-client:

Build your own chat window
==========================

With `loadMode` set to `client`, the page loads :file:`ChatbotClient.js`. Import it and listen to its events:

.. code-block:: javascript

   const url = document.querySelector('script[src*="/JavaScript/ChatbotClient.js"]').src;
   const { ChatbotClient } = await import(url);
   const client = new ChatbotClient({ endpoint: '/_chatbot/ask', maximumHistoryTurns: 6 });

   client.addEventListener('status', (event) => showProgress(event.detail.code));
   client.addEventListener('token', (event) => answer.append(event.detail.text));
   client.addEventListener('sources', (event) => showSources(event.detail.sources));
   client.addEventListener('notice', (event) => showNotice(event.detail.text));
   client.addEventListener('error', (event) => showError(event.detail.code, event.detail.retryAfter));
   await client.ask('How long is the notice period?');

`status`, `token`, `sources`, `notice`, `done` and `error` carry the objects of the answer, see :ref:`chat`. Show
the status until the first token arrives and the notice with the answer; the error code `busy` means the site answers
many questions at the moment. Every question ends with exactly one `done` or `error`. `cancel()` stops the running
question and `clear()` forgets the conversation, which the client keeps in the browser tab. Objects of an unknown
type are skipped.

.. _frontend-good-to-know:

Good to know
============

*   Answers and source titles are shown as text. Render them with `textContent` in your own window as well.
*   The chat window can be used with the keyboard alone: Enter sends, Escape closes. Screen readers announce each
    answer once it is complete.
*   The sources of an answer are numbered with the numbers the answer cites them with: "2." in the list is `[2]` in
    the text. Only cited sources are listed.
*   While the chat window is open, the button that opens it is hidden; closing the window shows it again and moves
    the focus back to it.
*   Below the sources of every answer the chat window shows that the linked pages are binding. The answer itself is
    written by a language model and can be wrong; deadlines, dates and fees always need a look at the linked page.
    The text is :confval:`solrChatbot-chat-noticeText`.
*   You are responsible for the contrast of the colours you set: at least 4.5:1 for text and 3:1 for controls, also
    against the page behind the button. Keep a visible focus outline and the size of the controls.
*   When many visitors ask at the same time, the chat window asks to try again shortly, see :ref:`chat-peak-load`.
*   The conversation stays in the browser tab until the visitor starts a new one or closes the tab. Nothing is
    stored on the server.
