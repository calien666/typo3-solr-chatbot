# Tasks

## 1. Feasibility (blocks all further tasks)

- [x] 1.1 Functional test: `IndexingResponseCaptureMiddleware` placed between `apache-solr-for-typo3/indexing` and
      `typo3/cms-frontend/content-length-headers` sees the rendered HTML of an indexing request, and the listener on
      `BeforePageDocumentIsProcessedForIndexingEvent` can read it from the runtime cache

## 2. Configuration

- [x] 2.1 Site settings: chatbot enabled, content element id pattern, minimum and maximum chunk length, overlap;
      unit tests first, then `ChunkingConfiguration` (readonly DTO) and its factory

## 3. Chunk building (unit tested)

- [x] 3.1 HTML fixtures (fluid_styled_content, containers, search markers, broken markup), then `ChunkExtractor`
- [x] 3.2 Unit tests for every sizing scenario, then `ChunkSizer`
- [x] 3.3 Unit tests for field inheritance and content, then `ChunkDocumentFactory`

## 4. EXT:solr integration (functional tests)

- [x] 4.1 Tests, then `IndexingResponseCaptureMiddleware`
- [x] 4.2 Tests, then the listener on `BeforeDocumentsAreIndexedEvent` writing chunks with
      `VectorDocumentWriter`, after EXT:solr's field processing
- [x] 4.3 Tests against WireMock, then `StaleChunkRemover`
- [x] 4.4 Test that chunking failures are logged and the page document is still indexed
- [x] 4.5 Functional tests against WireMock (query, severities, disabled site), then the reports status for indexed
      pages without chunks

## 5. Site search exclusion

- [x] 5.1 Site set TypoScript excluding `isChatbotChunk_boolS:true` from search, suggest and facets
- [x] 5.2 Integration tests for the search and suggest scenarios

## 6. Integration

- [x] 6.1 Integration tests against Solr 10.0: create, update, delete content element, delete page, access
      restriction, translation, only chunks have vectors
- [x] 6.2 Integration test of the pages-without-chunks query against Solr 10.0

## 7. Documentation

- [x] 7.1 `INTEGRATOR.md` and `Documentation/`: settings, custom selectors, reindexing

## 8. Completion

- [x] 8.1 All lanes of the AGENTS.md definition of green pass, including `integration`
- [x] 8.2 `openspec validate add-chunk-indexing --strict` passes
- [x] 8.3 Archive with `openspec archive add-chunk-indexing --yes` and commit the result
