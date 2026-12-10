# Tasks

## 1. Feasibility (blocks all further tasks)

- [ ] 1.1 Functional test: `IndexingResponseCaptureMiddleware` placed between `apache-solr-for-typo3/indexing` and
      `typo3/cms-frontend/content-length-headers` sees the rendered HTML of an indexing request, and the listener on
      `BeforePageDocumentIsProcessedForIndexingEvent` can read it from the runtime cache
- [ ] 1.2 Integration test: does Solr's `textToVector` processor skip documents without `vectorContent` without
      errors? If not, stop and update the spec ("Pages are not embedded") after the maintainer's decision

## 2. Configuration

- [ ] 2.1 Site settings: chatbot enabled, content element selector, minimum and maximum chunk length, overlap;
      extend `ChatbotConfiguration` with unit tests first

## 3. Chunk building (unit tested)

- [ ] 3.1 HTML fixtures (fluid_styled_content, containers, search markers, broken markup), then `ChunkExtractor`
- [ ] 3.2 Unit tests for every sizing scenario, then `ChunkSizer`
- [ ] 3.3 Unit tests for field inheritance and content, then `ChunkDocumentFactory`

## 4. EXT:solr integration (functional tests)

- [ ] 4.1 Tests, then `IndexingResponseCaptureMiddleware`
- [ ] 4.2 Tests, then the listener adding chunks on `BeforePageDocumentIsProcessedForIndexingEvent`
- [ ] 4.3 Tests, then the listener removing `vectorContent` from page documents
- [ ] 4.4 Tests against WireMock, then `StaleChunkRemover`
- [ ] 4.5 Test that chunking failures are logged and the page document is still indexed

## 5. Site search exclusion

- [ ] 5.1 Site set TypoScript excluding `isChatbotChunk_boolS:true` from search, suggest and facets
- [ ] 5.2 Integration tests for the search and suggest scenarios

## 6. Integration

- [ ] 6.1 Integration tests against Solr 10.0: create, update, delete content element, delete page, access
      restriction, translation

## 7. Documentation

- [ ] 7.1 `INTEGRATOR.md` and `Documentation/`: settings, custom selectors, reindexing

## 8. Completion

- [ ] 8.1 All lanes of the AGENTS.md definition of green pass, including `integration`
- [ ] 8.2 `openspec validate add-chunk-indexing --strict` passes
- [ ] 8.3 Archive with `openspec archive add-chunk-indexing --yes` and commit the result
