# Design: add-record-chunk-sources

## Context

EXT:solr treats `tt_content` as part of the page, never as an index item of its own (verified in EXT:solr 14):

- `DataUpdateHandler::handleContentElementUpdate()` and `handleContentElementDeletion()` requeue the **page**
  (`pid`), not a `tt_content` item.
- `GarbageRemover\StrategyFactory` maps `tt_content` to `PageStrategy`, whose `collectPageGarbageByContentChange()`
  deletes the documents of the **page**.

An Index Queue configuration with `table = tt_content` would therefore work against EXT:solr: changes would requeue
the page instead of the record, and garbage collection would never remove the record documents. This design keeps
the page as the indexed item and only changes where the chunk text comes from.

Records with detail pages (news, events) are different: EXT:solr indexes them through their own Index Queue
configuration as documents with `type = <table>`, and `RecordStrategy` removes them by `type`, `uid`, `siteHash`.
Chunks that copy these fields are removed together with their record.

## Decisions

- **Source per document, not a second indexing pipeline.** `ChunkIndexingListener` stays on
  `BeforeDocumentsAreIndexedEvent`. It looks up the source configured for the index queue configuration of the
  item (`pages`, `news`, …) and asks it for `ContentElementText` objects; sizing, document factory, stale chunk
  removal and the vector writer stay as they are.
- **`contentElements` reads `tt_content` like the frontend would show it to the variant being indexed:**
  - language: records of the page document's language, with overlays in connected mode and the language's fallback
    type (strict, fallback, free);
  - visibility: `DeletedRestriction`, `HiddenRestriction`, start and end time explicitly, because the indexing context
    must not decide this;
  - access: `FrontendGroupRestriction` with the frontend user groups of the indexing request, which EXT:solr sets for
    each page document variant, so a group variant gets exactly the elements its visitors see;
  - colPos: configurable list (site setting `solrChatbot.chunking.colPos`), default all; EXT:container children are
    attached to their parent, whose header becomes part of the heading path;
  - text: `header`, `subheader`, `bodytext` (RTE HTML through the existing block parser), `table` rows for
    `CType = table`, `bullets`; further columns per CType configurable for Content Blocks or custom CTypes (site
    setting `solrChatbot.chunking.typeFields`, entries `CType:field,field`).
  - anchor: `c<uid>` as fluid_styled_content renders it, independent of the markup: in connected mode the uid of
    the default language record (the overlay keeps it, the translation's uid is `_LOCALIZED_UID`), in free mode the
    translated record's own uid.
- **`recordFields`** reads configured fields of the record behind the document (`title`, `teaser`, `bodytext`, …) in
  the language of the document, plus, if configured, related content elements through a relation column (e.g.
  `content_elements` of EXT:news), handled like the `contentElements` source. The record document's `url` is the
  chunk URL; there is no anchor unless a related content element provides one.
- **Extension point.** `ChunkSourceInterface` (`identifier(): string`,
  `texts(ChunkSourceContext): list<ContentElementText>`), registered with an attribute and collected through a tagged
  iterator, so an extension for EXT:news or a custom record type ships its own source. Two events:
  - `ModifyContentElementTextEvent` – change or drop the text of one element or record field before sizing;
  - `AfterChunkDocumentsCreatedEvent` – change the chunk documents (e.g. add fields for retrieval filters).
- **Configuration.** The page source is the site setting `solrChatbot.chunking.pageSource`, an `enum` of the
  registered page sources, default `renderedHtml`. Records are mapped in TypoScript next to their index queue
  configuration, because site setting definitions have no map type and a record type is configured there anyway:

  ```typoscript
  plugin.tx_solr.index.queue.news.chatbot {
      source = recordFields
      fields = title, teaser, bodytext
      contentElementRelation = content_elements
      metadata = datetime, category_stringM
  }
  ```

  A factory reads both into `final readonly` DTOs: the setting from the site, the mapping from EXT:solr's
  `TypoScriptConfiguration::getIndexQueueConfigurationByName()` of the item's site. Without a `chatbot` block a
  record type gets no chunks. The default keeps today's behaviour; nothing changes for existing sites.

## Risks / Trade-offs

- `contentElements` misses what only rendering produces: plugins, TypoScript-generated content, data processors,
  inline records rendered by templates. → `renderedHtml` stays the default; documentation compares both.
- Reimplementing the frontend's language overlay and access logic can drift from the frontend. → Use core APIs
  (`PageRepository` overlays, `FrontendGroupRestriction` with the variant's groups) instead of hand-written queries,
  and cover strict, fallback and free mode, group variants and start and end times with functional tests.
- Detail records render content the record table does not hold (e.g. related products, author boxes). → Accepted;
  the events let an integrator add text.
- A record source can only chunk records EXT:solr indexes. → Out of scope by design; garbage collection depends on
  EXT:solr's document.

## Record indexing in EXT:solr 14 (read from the code of 14.0.2, to be pinned by tests)

- Records go through the same `SolrIndexingMiddleware` as pages, with the action `indexRecords`
  (`handleRecordIndexing()` → `indexRecordItem()`). After the TypoScript field mapping and the field processing,
  `BeforeDocumentsAreIndexedEvent` is dispatched with the record document, the item and the request (site,
  language). The existing listener therefore hooks into record indexing without a mechanism of its own, for every
  table EXT:solr indexes: EXT:news, EXT:calendarize, custom product records alike.
- The `access` of a record document is `r:<fe_group of the record>` (`getRecordAccessRootline()`); the access of
  the storage folder or of the detail page is not part of it. Chunks inherit exactly this, so the chatbot shows a
  record to the same visitors as the site search does. Documented, not changed.
- Records have no rendered HTML in this path, so `recordFields` is the only meaningful source for them.

## Metadata for structured questions

Record chunks inherit configurable fields of the record document besides the identity fields, e.g. the date,
end date, categories or a product group, so a later change can filter and sort chunks by them in retrieval. The
mapping names Solr fields of the record document, because their names depend on the integrator's EXT:solr index
configuration.
