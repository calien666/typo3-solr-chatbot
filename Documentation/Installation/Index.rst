.. include:: /Includes.rst.txt

.. _installation:

============
Installation
============

Composer mode
=============

Require the package in the project root:

..  code-block:: bash

    composer require calien/solr-chatbot

Then include the site set of the extension in your site configuration.

Classic mode
============

#. Download the extension from the GitHub repository and place it in :file:`typo3conf/ext/solr_chatbot`. It is
   not published in the TYPO3 Extension Repository yet.
#. Activate the extension in the Extension Manager.
#. Make sure EXT:solr 14 is installed and active.

Site set
========

Include the site set `calien/solr-chatbot` in your site configuration. It depends on the site set of EXT:solr and
carries the :ref:`settings <configuration>` of the extension. Then follow :ref:`solr-ollama`.
