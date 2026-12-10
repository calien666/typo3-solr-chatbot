# Proposal: add-record-chunk-sources

## Why

Chunks are built from the rendered page HTML only. That ties the chatbot to the markup of the site package: change
`improve-content-element-detection` covers both frame variants of fluid_styled_content and configurable attributes,
but a site package whose markup marks no content elements at all still produces no chunks. The content itself is
available as structured data in `tt_content`, and the same holds for records shown on detail pages (news, events),
which EXT:solr indexes as documents of their own and which today get no chunks at all.

## What Changes

- A **chunk source** decides where the text of a document's chunks comes from. Sources are services implementing
  `ChunkSourceInterface`, registered by attribute; third-party extensions add their own.
- Shipped sources:
  - `renderedHtml` – the current behaviour (page HTML captured during indexing).
  - `contentElements` – the `tt_content` records of the page, read from the database, without rendering.
  - `recordFields` – configured fields of an indexed record (e.g. `tx_news_domain_model_news`), optionally with its
    related content elements.
- The site setting `solrChatbot.chunking.pageSource` selects the source for pages. Records are mapped to a source
  and its fields in TypoScript, next to their EXT:solr index queue configuration
  (`plugin.tx_solr.index.queue.<name>.chatbot`).
- **PSR-14 events** let integrators change the text of a content element or record before chunking and the chunk
  documents before they are written.
- Chunks of records inherit `type`, `uid`, `siteHash`, language, `access` and `url` of the record document, so
  EXT:solr's garbage collection (`RecordStrategy`) removes them with the record.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `chunk-indexing`: chunks can be built from content element records and from indexed records, not only from the
  rendered page HTML.

## Impact

- New: `ChunkSourceInterface`, a source registry, three sources, two events, a site setting, the TypoScript record
  mapping, documentation of the extension point in `Documentation/Developer/`.
- `ChunkIndexingListener` handles every document type with a configured source, not only `pages`. Stale chunks are
  already removed by the id of the document they belong to (`chunkPageDocument_stringS`), which works for record
  documents unchanged.
- Relies on change `improve-content-element-detection` for chunks without anchor, which link to the document URL
  without fragment.
- Unchanged: the trigger. EXT:solr already requeues the page on every `tt_content` change and deletes the page's
  documents on content garbage, so the `contentElements` source needs no update handling of its own.
- Out of scope: indexing records EXT:solr does not index itself, rendering single records through the frontend,
  Content Blocks field mapping beyond configurable column names.
