# Design

## Context

- EXT:solr 14 ships the `textToVector` chain (`vectorContent` → `vector`, model `language-models`) and the
  `knn_text_to_vector` query parser in its configset, using the Solr 10.0 class names.
- `SolrWriteService` adds `update.chain=textToVector` only when `TypoScriptConfiguration::isVectorSearchEnabled()`
  is true, which is `plugin.tx_solr.search.query.type > 0`. With `query.type = 1` the site search itself becomes a
  pure vector search without highlighting.
- The `vector` field type is `knn_vector` with `vectorDimension="${solr.vector.dimension:768}"`.

## Goals / Non-Goals

**Goals:**

- One reproducible way to put the Ollama embedding model into every core of a site.
- Vectors for chatbot chunks while the site search stays lexical (`query.type = 0`).
- Early, visible failure when the setup cannot work (wrong Solr version, dimension mismatch, Ollama down).

**Non-Goals:**

- Supporting Solr versions other than 10.0.x.
- Embedding pages; only chunks need vectors.

## Decisions

- **OpenAI-compatible API instead of a native Ollama client.** Solr 10.0 only bundles the Cohere, Hugging Face,
  Mistral and OpenAI LangChain4j providers; Ollama serves an OpenAI-compatible `/v1/embeddings` endpoint.
- **Model definition built by a factory from a configuration DTO.** The upload command stays thin; the factory is
  unit tested against the exact JSON the model store expects.
- **Upload replaces.** The command deletes an existing `language-models` model before uploading, so a changed
  embedding model or URL always takes effect. A changed embedding model requires a full reindex; the command says
  so in its output.
- **Vectors only during indexing.** `query.type = 1` is applied to the indexing sub-request only (TypoScript
  condition on the indexing request), so `SolrWriteService` sends the chain while the site search keeps
  `query.type = 0`. Task 1 verifies that `SolrWriteService` reads the configuration of the indexing request. If it
  does not, the change stops and the maintainer decides whether the site search may become a vector search; the
  spec is updated before any further work.
- **Recommended default embedding model:** a multilingual model with 768 dimensions (e.g. `embeddinggemma`), so the
  EXT:solr default `solr.vector.dimension` fits. Other models require setting `solr.vector.dimension` and
  recreating the cores; the dimension status check catches a mismatch.

## Risks / Trade-offs

- The OpenAI-compatible path through LangChain4j is untested with Ollama in Solr 10.0 → task 1 proves it against a
  real Solr 10.0 and Ollama before anything else is built.
- Missing or broken model: EXT:solr indexes documents without vectors and logs "Could not vectorise"; vector
  queries fail with HTTP 500. The status checks and the retrieval fallback (change `add-hybrid-retrieval`) limit
  the impact.
- Every indexed chunk costs one embedding call during indexing; full reindexes of large sites take noticeably
  longer.
