# Solr Chatbot

`calien/solr-chatbot` (extension key `solr_chatbot`) adds a chatbot to a TYPO3 website. It answers visitor questions
from the site's own content (retrieval-augmented generation) and links to the content elements the answer is based
on.

- During EXT:solr page indexing every page is additionally split into chunks at content element boundaries, read
  from the rendered page or from the content element records. Records EXT:solr indexes, such as news, get chunks of
  their fields and content elements. The chunks live in the same Solr core as the regular site search.
- Solr's `language-models` module turns the chunk text into vectors with an Ollama embedding model.
- A frontend endpoint retrieves matching chunks (lexical and vector search, fused in PHP) and lets an Ollama chat
  model answer. The answer is streamed to the browser.
- A framework-free JavaScript client and an optional default widget show the chat.

## Status

The extension is under development. Features arrive through the OpenSpec changes in `openspec/changes/`; what is
implemented is described in `openspec/specs/` and in the documentation.

## Requirements

| Component | Supported |
| :--- | :--- |
| TYPO3 | 14.3 LTS only |
| EXT:solr (`apache-solr-for-typo3/solr`) | ^14.0 |
| Apache Solr | 10.0.x only, with the `language-models` module enabled |
| Ollama | Current release; embeddings through its OpenAI-compatible API (`/v1`) |
| Installation modes | Composer mode and classic mode |

Solr 10.1 is not supported: it renamed the `language-models` classes, so the configset shipped by EXT:solr 14 does
not load there.

## Installation

### Composer mode

```bash
composer require calien/solr-chatbot
```

Include its site set in your site configuration.

### Classic mode

1. Place the extension in `typo3conf/ext/solr_chatbot` (download it from the GitHub repository; it is not
   published in the TYPO3 Extension Repository yet).
2. Activate it in the Extension Manager. EXT:solr 14 must be installed and active.
3. Include the site set of the extension in your site configuration.

## Documentation

- [INTEGRATOR.md](INTEGRATOR.md): configuration, TypoScript, the HTTP API contract and building a custom UI.
- [DEVELOPER.md](DEVELOPER.md): architecture, build and test setup.
- `Documentation/`: the rendered TYPO3 manual.

## Licence

GPL-2.0-or-later, see the file `LICENSE`.
