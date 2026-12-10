# Tasks

## 1. Feasibility (blocks all further tasks)

- [x] 1.1 Integration test: upload an `OpenAiEmbeddingModel` definition pointing at Ollama `/v1` to a Solr 10.0
      core with the EXT:solr 14 configset, index a document through the `textToVector` chain, assert a `vector`
      of the expected length
- [x] 1.2 Integration test: a page indexed by EXT:solr with `query.type = 0` has no vector. (A TypoScript condition
      for the indexing request only worked through EXT:solr's internal configuration request and was rejected; the
      extension writes its documents through the chain itself, see design)
- [x] 1.3 Measure the index and memory growth for a sample site and record it in `DEVELOPER.md`

## 2. Configuration

- [x] 2.1 Site settings `solrChatbot.ollama.url` and `solrChatbot.ollama.embeddingModel` in the site set
- [x] 2.2 Unit tests, then `ChatbotConfiguration` (readonly DTO) and its factory reading the site settings

## 3. Model definition and upload

- [x] 3.1 Unit tests for the model definition factory (scenarios "Definition from site settings", "Trailing slash")
- [x] 3.2 Implement the model definition factory
- [ ] 3.3 Functional tests against WireMock for `solr-chatbot:model:upload` (two cores, replace, missing model store)
- [ ] 3.4 Implement the model store client and the command

## 4. Status checks

- [ ] 4.1 Functional tests against WireMock for each status scenario
- [ ] 4.2 Implement the status provider for the reports module

## 5. Vector document writer

- [ ] 5.1 Functional tests against WireMock for `VectorDocumentWriter` (scenario "Writing documents": chain
      parameter, write connection), then the implementation

## 6. Documentation

- [ ] 6.1 `INTEGRATOR.md` and `Documentation/`: enabling the Solr module, choosing an embedding model,
      `solr.vector.dimension`, running the upload command, reindexing

## 7. Completion

- [ ] 7.1 All lanes of the AGENTS.md definition of green pass, including `integration`
- [ ] 7.2 `openspec validate add-embedding-model-setup --strict` passes
- [ ] 7.3 Archive with `openspec archive add-embedding-model-setup --yes` and commit the result
