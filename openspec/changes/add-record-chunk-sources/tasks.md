# Tasks

## 1. Feasibility (blocks all further tasks)

- [x] 1.1 Functional test with a fixture record table: `BeforeDocumentsAreIndexedEvent` is dispatched for a record
      item with site, language and the processed record document (expected from `indexRecordItem()`)
- [x] 1.2 Functional test: the record document's `access` is `r:<fe_group>` of the record and ignores the detail
      page's access (expected from `getRecordAccessRootline()`)
- [x] 1.3 Functional test: `PageRepository` overlays and `FrontendGroupRestriction` with the groups of a page document
      variant return the content elements the frontend renders, for strict, fallback and free mode

## 2. Extension point

- [ ] 2.1 Unit tests, then `ChunkSourceInterface`, `ChunkSourceContext` and the source registry (tagged iterator)
- [ ] 2.2 Functional tests, then `ModifyContentElementTextEvent` and `AfterChunkDocumentsCreatedEvent`
- [ ] 2.3 Move the current behaviour into the source `renderedHtml`; existing tests stay green unchanged

## 3. Configuration

- [ ] 3.1 Unit tests first, then the site setting `solrChatbot.chunking.pageSource` and its DTO
- [ ] 3.2 Functional tests first, then reading `plugin.tx_solr.index.queue.<name>.chatbot` of the item's site into a
      record mapping DTO

## 4. Sources

- [ ] 4.1 Functional tests for every `contentElements` scenario, then the source
- [ ] 4.2 Functional tests for the `recordFields` scenarios, then the source
- [ ] 4.3 `ChunkIndexingListener` handles every document type with a configured source; unknown source logged

## 5. Integration

- [ ] 5.1 Integration tests against Solr 10.0: content elements without frame, group variant, news record with
      chunks, record deletion removes its chunks

## 6. Documentation

- [ ] 6.1 `INTEGRATOR.md` and `Documentation/`: choosing a source, record mapping, comparison of both page sources,
      record access (`r:<fe_group>`, the detail page's access does not apply)
- [ ] 6.2 `Documentation/Developer/`: writing a chunk source, both events with examples

## 7. Completion

- [ ] 7.1 All lanes of the AGENTS.md definition of green pass, including `integration`
- [ ] 7.2 `openspec validate add-record-chunk-sources --strict` passes
- [ ] 7.3 Archive with `openspec archive add-record-chunk-sources --yes` and commit the result
