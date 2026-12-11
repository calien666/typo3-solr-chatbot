.. include:: /Includes.rst.txt

.. _faq:

===
FAQ
===

Questions site owners, integrators and editors ask about the chatbot, with short answers and links to the details.

Why does the chatbot not know a page or a content element?
==========================================================

Usually for one of these reasons:

*   The page was not indexed again since it changed. Chunks are written when EXT:solr indexes the page, see
    :ref:`indexing-reindex`.
*   The site package marks its content elements in a way the extension does not detect. Check the settings for
    content element detection, see :ref:`indexing-markup`, or read the content element records instead of the
    markup, see :ref:`indexing-sources`.
*   The page has no text of its own, for example only a plugin, a form or images. Such pages have no chunks.

The module :guilabel:`Apache Solr > Chatbot chunks` shows the chunks of every page and lists the pages without
chunks, see :ref:`indexing-overview`.

Who is responsible for deadlines and figures the chatbot gives?
===============================================================

The editors of the pages. The chatbot only knows what the indexed pages show, so a wrong date on a page is a wrong
date in the chatbot. A corrected page reaches the chatbot when it is indexed again, see
:ref:`indexing-good-to-know`.

Are the answers of the chatbot binding?
=======================================

No. A language model writes them from the indexed pages, so they can be incomplete or wrong. Every answer links its
sources and says that the linked pages are binding; the model is told to copy dates, deadlines and fees exactly and
to cite their source. The notice is :confval:`solrChatbot-chat-noticeText`. See :ref:`chat-good-to-know`.

Does the chatbot store what visitors ask?
=========================================

No. The extension stores neither questions nor answers; a follow-up question sends the earlier conversation along.
Logs of the web server, of proxies and of Ollama are in the hands of the operator. See :ref:`chat-good-to-know`.

What happens when many visitors ask at the same time?
=====================================================

Each site writes at most :confval:`solrChatbot-concurrency-maximumAnswers` answers at once. Further questions get
the answer that the chatbot is busy, without waiting, and visitors are asked to try again shortly. How many answers
your server can write at once depends on Ollama and on the PHP workers, see :ref:`chat-peak-load`.

Can we name the chat window in our accessibility statement?
===========================================================

Yes, with its default colours and texts. The chat window targets WCAG 2.2 level AA, which covers BITV 2.0 and
EN 301 549, and every change is checked with an axe-core scan and tests for keyboard use, focus, announcements,
zoom and motion. Colours, fonts and sizes you change are yours to check: text needs a contrast of at least 4.5:1,
controls 3:1. See :ref:`frontend-accessibility`.

Can visitors see content from protected pages?
==============================================

Only if the access settings allow it. Every chunk copies the access of its page and is only found where its page is
found. Correct frontend user groups on pages and content elements are the task of integrators and editors, see
:ref:`indexing-good-to-know`.

Can the chatbot answer from news or other records?
==================================================

Yes, if EXT:solr indexes them through an index queue configuration. A `chatbot` block in that configuration names the
fields to read and, for example, the content elements of a news record. Records without it get no chunks. See
:ref:`indexing-records`.

Why does the chatbot show a news record whose detail page is protected?
=======================================================================

EXT:solr gives a record document the access of the record's own frontend user groups only. The access of the detail
page or of the storage folder does not count, in the site search as in the chatbot. Restrict the record itself to
the user groups that may see it. See :ref:`indexing-good-to-know`.

What happens when Ollama or Solr is down?
=========================================

When Ollama is down while a page is indexed, the page loses its chunks until it is indexed again, and the TYPO3 log
names the page. The site search keeps working, because EXT:solr still indexes the page itself. When Solr is down,
neither the site search nor the chatbot can work. See :ref:`solr-ollama-good-to-know`.

Why does the chatbot know a page in one language but not in another?
====================================================================

Each language has its own chunks, built from that language version of the page. A page without translation, or with
an outdated one, gives the chatbot nothing or outdated text in that language. Keeping the translations current is the
editors' task, see :ref:`indexing-good-to-know`.

Do we need a GPU? How long does a reindex take?
===============================================

No GPU is needed. On a CPU-only machine, embedding takes about 0.1 seconds per chunk, so a site with 1,000 pages and
10 chunks each spends about 18 minutes on embeddings in a full reindex. See :ref:`solr-ollama-good-to-know`.

What changes when we switch the embedding model?
================================================

Upload the new model and reindex the whole site: vectors of different models cannot be compared. A model with
another dimension also needs new Solr cores. See :ref:`solr-ollama-upload` and :ref:`solr-ollama-dimension`.
