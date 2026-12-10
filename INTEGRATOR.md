# Integrator guide

How to configure Solr Chatbot, wire it into a site and build your own user interface. For installation see the
[README](README.md).

The extension is under development. Sections without content say which OpenSpec change delivers them.

## Configuration

Settings are site settings, delivered by the site set of the extension. The settings are not implemented yet.
They arrive with the following changes:

- Ollama URL and embedding model: `add-embedding-model-setup`.
- Retrieval result count and minimum score: `add-hybrid-retrieval`.
- Chat model, system prompt, input limits and rate limit: `add-chat-endpoint`.
- What the frontend loads (widget, client only, nothing): `add-frontend-client`.

## Solr and Ollama setup

Uploading the embedding model to Solr's model store and the status checks in the reports module are not
implemented yet. They are delivered by `add-embedding-model-setup`, including the console command
`solr-chatbot:model:upload`.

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

| Command | Delivered by |
| :--- | :--- |
| `solr-chatbot:model:upload` | `add-embedding-model-setup` |
| `solr-chatbot:ask` | `add-chat-endpoint` |
