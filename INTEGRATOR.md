# Integrator guide

How to configure Solr Chatbot, wire it into a site and build your own user interface. For installation see the
[README](README.md).

The extension is under development. Sections without content say which OpenSpec change delivers them.

## Configuration

Settings are site settings, delivered by the site set `calien/solr-chatbot`. Set them in the site settings module or
in the site's `settings.yaml`.

| Setting | Type | Default | Effect |
| :--- | :--- | :--- | :--- |
| `solrChatbot.ollama.url` | URL | `http://localhost:11434` | Base URL of Ollama, without `/v1`, as **Solr** reaches it |
| `solrChatbot.ollama.embeddingModel` | string | `embeddinggemma` | Ollama model that turns chunks and questions into vectors |

```yaml
solrChatbot:
  ollama:
    url: 'http://ollama:11434'
    embeddingModel: 'embeddinggemma'
```

Further settings arrive with later changes: retrieval result count and minimum score (`add-hybrid-retrieval`); chat
model, system prompt, input limits and rate limit (`add-chat-endpoint`); what the frontend loads
(`add-frontend-client`).

## Solr and Ollama setup

1. **Solr 10.0 with the `language-models` module.** The `solr.xml` shipped with EXT:solr already loads it. With
   your own `solr.xml`, add `language-models` to the modules, for example with the environment variable
   `SOLR_MODULES=language-models`.
2. **An embedding model in Ollama**, for example `ollama pull embeddinggemma`. Its vectors must have as many
   dimensions as the `vector` field of the Solr cores: EXT:solr's configset reads the Java system property
   `solr.vector.dimension`, default 768, which fits `embeddinggemma`. For another model, set the property (EXT:solr's
   Docker image: environment variable `SOLR_VECTOR_DIMENSION`) and recreate the cores.
3. **Upload the model** to every core of the site:

   ```bash
   vendor/bin/typo3 solr-chatbot:model:upload <site identifier>
   ```

   Run it again whenever the Ollama URL or the embedding model changes. It replaces the existing model and says
   when a full reindex is needed: vectors created by another model are not comparable.
4. **Check the reports module.** The section "Solr Chatbot" reports for every site with the chatbot set whether
   Solr is 10.0.x, Ollama answers, the embedding model is installed and its dimension matches the `vector` field.
5. **Reindex the site** with EXT:solr's index queue, so the chunks are written with vectors.

The site search keeps its query type: the extension never sets `plugin.tx_solr.search.query.type`. Only the
chatbot's chunks are embedded, pages are not.

## Indexing

Splitting pages into chunks is not implemented yet. It is delivered by `add-chunk-indexing`.

## TypoScript

No TypoScript is provided yet. Whatever TypoScript the extension needs is documented here together with the change
that adds it.

## HTTP API contract

The public chat endpoint is not implemented yet. It is delivered by `add-chat-endpoint`: a `POST` request to
`<site base>/_chatbot/ask` answered with an NDJSON stream. This section will hold the request format, the stream
events and the error cases. The contract is public API for integrators; changes to it are breaking changes.

## Building a custom UI

Integrators can build their own UI on the HTTP API or on the dependency-free JavaScript client module. Neither is
implemented yet. The client and the default widget are delivered by `add-frontend-client`; the HTTP API by
`add-chat-endpoint`.

## Console commands

| Command | Purpose | Delivered by |
| :--- | :--- | :--- |
| `solr-chatbot:model:upload <site>` | Upload the embedding model to the Solr cores of a site | `add-embedding-model-setup` |
| `solr-chatbot:ask` | Not implemented yet | `add-chat-endpoint` |
