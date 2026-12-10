# Proposal

## Why

The chatbot needs vectors for its chunks and for visitor questions. Solr 10.0's `language-models` module can create
them itself during indexing (`textToVector` update chain) and at query time (`knn_text_to_vector`), but only after
an embedding model named `language-models` has been uploaded to the model store of every core. Solr 10.0 has no
native Ollama integration, so the model must reach Ollama through its OpenAI-compatible API.

## What Changes

- A model definition for the Solr model store: LangChain4j `OpenAiEmbeddingModel`, `baseUrl` = Ollama URL + `/v1`,
  the embedding model from the site settings, a placeholder API key, name `language-models`.
- A console command `solr-chatbot:model:upload` that uploads (or replaces) this definition in every Solr core of a
  site.
- Site settings for the Ollama URL and the embedding model.
- Reports module status checks: Solr version is 10.0.x, Ollama reachable, embedding model available, embedding
  dimension equals the dimension of the `vector` field.
- A writer that sends the extension's own documents through the `textToVector` chain, so only those documents are
  embedded and the site search keeps its query type (see design).

## Capabilities

### New Capabilities

- `embedding-model`: providing an Ollama embedding model to Solr's `language-models` module and checking that the
  setup is usable.

### Modified Capabilities

None.

## Impact

- Relies on EXT:solr 14 facts listed in AGENTS.md section 6: model name `language-models`, chain `textToVector`,
  `vector` field dimension from `solr.vector.dimension`, chain only sent by EXT:solr when `query.type > 0`, and the
  write endpoint of EXT:solr's Solr connection.
- Relies on Ollama's OpenAI-compatible `/v1/embeddings` endpoint and LangChain4j's `OpenAiEmbeddingModel` shipped
  with Solr 10.0.
- Out of scope: Solr 10.1 and its native `OllamaEmbeddingModel`, any other embedding provider, shipping or changing
  the EXT:solr configset, computing embeddings in PHP.
