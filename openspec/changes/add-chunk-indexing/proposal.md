# Proposal

## Why

EXT:solr indexes a whole page as one document. For retrieval-augmented answers that is too coarse: one vector per
page blurs the meaning, and whole pages overload the prompt. Content elements are natural, self-contained units
with their own anchor (`#c<uid>`), so the chatbot needs one or more chunks per content element, kept in sync with
the page index.

## What Changes

- During EXT:solr page indexing, the rendered page HTML is split at content element boundaries into chunks, which
  the extension writes as extra Solr documents of the same page through the `textToVector` chain (writer from change
  `add-embedding-model-setup`).
- Chunks inherit site, language, access and URL from the page document and carry `isChatbotChunk_boolS:true`, a
  `chunkAnchor_stringS` and a context-enriched `vectorContent`.
- Short content elements are merged, long ones are split.
- Stale chunks of a page are removed whenever the page is indexed again.
- Only chunks are embedded; EXT:solr writes the page document without the chain.
- The site search, suggest and facets exclude chunks.

## Capabilities

### New Capabilities

- `chunk-indexing`: creating, updating and removing chatbot chunks in the Solr index together with the pages they
  come from.

### Modified Capabilities

None.

## Impact

- Relies on EXT:solr 14's `SolrIndexingMiddleware` (`apache-solr-for-typo3/indexing`, request attribute
  `solr.indexingInstructions`), `AfterPageDocumentIsCreatedForIndexingEvent`,
  `BeforePageDocumentIsProcessedForIndexingEvent` and its garbage collection by `type`, `uid` and `siteHash`.
- Relies on change `add-embedding-model-setup` for vectors and for `VectorDocumentWriter`; chunks are useful for
  lexical retrieval without a model.
- Uses `masterminds/html5`, which TYPO3 core already requires; no new dependency.
- Out of scope: indexing records other than pages (news etc.), chunking content that is not inside the
  `TYPO3SEARCH_begin`/`TYPO3SEARCH_end` markers, a separate Solr core.
