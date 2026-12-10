# Design

## Context

`SolrIndexingMiddleware::handlePageIndexing()` renders the page in a frontend sub-request, builds the page document
and dispatches `AfterPageDocumentIsCreatedForIndexingEvent`, `BeforePageDocumentIsProcessedForIndexingEvent`
(`addDocuments()`) and `BeforeDocumentsAreIndexedEvent`. None of the events carries the rendered HTML.

## Goals / Non-Goals

**Goals:**

- Chunks built from exactly the HTML a visitor of the page sees, including plugin output.
- Chunks that can never outlive or out-permission their page.

**Non-Goals:**

- Re-rendering content elements individually.
- Chunking non-page records.

## Decisions

- **Capturing the HTML with an inner middleware.** `IndexingResponseCaptureMiddleware` runs after
  `apache-solr-for-typo3/indexing` and before `typo3/cms-frontend/content-length-headers`, only for requests with
  `solr.indexingInstructions` and the action `indexPage`. It stores the response body in the runtime cache for the
  listener on `BeforeDocumentsAreIndexedEvent`.
- **Content element detection by id pattern.** Elements whose `id` matches a regular expression, default
  `/^c[0-9]+$/` as rendered by fluid_styled_content; configurable for site packages with other markup. A CSS
  selector would need `symfony/css-selector`, which TYPO3 core does not ship. Nested content elements (containers)
  produce chunks for the innermost elements that contain text; the container's heading becomes part of the
  heading path.
- **Sizing.** Elements below a minimum length are appended to the previous chunk of the same page; elements above a
  maximum length are split at headings, then paragraphs, with a configurable overlap.
- **The extension writes the chunks.** The listener on `BeforeDocumentsAreIndexedEvent` builds the chunks and
  writes them with `VectorDocumentWriter` to the core of the page's language instead of adding them to the event,
  because EXT:solr writes the event's documents without the `textToVector` chain while `query.type = 0`. It runs
  after EXT:solr's `fieldProcessingInstructions`: the `textToVector` chain has no date parsing, and Solr rejects the
  integer timestamps that `created` and `changed` hold before that processing.
- **Document identity.** `id` = page document id + `/chunk/<n>`; `type`, `uid`, `siteHash`, language, `access`,
  `url` and rootline are copied from the page document, so EXT:solr's garbage collection removes chunks with their
  page.
- **Stale chunks.** Every chunk carries the id of its page document in `chunkPageDocument_stringS`. Before the
  documents are written, the chunks with that page document id are deleted by query, so removed content elements
  disappear on the next indexing run. EXT:solr indexes a page once per language and combination of frontend user
  groups, each with its own page document id; deleting by page `uid` would let the last of these runs remove the
  chunks of the others.
- **Failure isolation.** A failure while building or writing chunks is logged and leaves the page document
  untouched; the page is still indexed.

## Risks / Trade-offs

- Site packages that do not render `id="c<uid>"` produce no chunks until the pattern is configured → the status
  "Solr Chatbot chunks" in the reports module lists indexed pages without chunks, with one query per core that
  excludes pages with chunks through a join on `chunkPageDocument_stringS` and returns at most five documents.
- Known limitation: when a content element stops being restricted to a user group, the chunks of the page document
  for that group stay until EXT:solr removes the page's documents. EXT:solr's garbage collection does that whenever
  the page or its content is changed in the backend; only changes that bypass the DataHandler leave them behind.
  They stay visible to that group only.
- More documents per core: index size and HNSW memory grow with the number of chunks (measured in
  `add-embedding-model-setup`, task 1.3).
- Suggest and facets may not honour the search filter → verified by tests; if not, the spec is updated.
