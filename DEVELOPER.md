# Developer guide

For contributors. The binding rules are in [AGENTS.md](AGENTS.md); this file describes how the pieces fit
together and how to build and test.

## Architecture

The extension is a retrieval-augmented generation pipeline on top of EXT:solr:

1. **Indexing.** EXT:solr indexes a page or record. In `BeforeDocumentsAreIndexedEvent`, after EXT:solr's field
   processing, `ChunkIndexingListener` asks a chunk source for the texts of the document and writes chunks, one or
   more per content element, as extra Solr documents of the same page or record. Chunks keep `type`, `uid`,
   `siteHash`, language and `access` of their document, so EXT:solr's garbage collection removes them with it. They
   carry `isChatbotChunk_boolS:true` and the date of their content in `chunkDate_dateS` (`ChunkDateResolver`).
   Changes: `add-chunk-indexing`, `add-record-chunk-sources`, `tune-retrieval`.
2. **Embedding.** The extension writes its chunks through Solr's `textToVector` update chain, which turns
   `vectorContent` into `vector` with the model named `language-models`; the model reaches Ollama through its
   OpenAI-compatible API. EXT:solr writes the page documents without the chain, because the site search keeps
   `query.type = 0`, so pages get no vectors. Change: `add-embedding-model-setup`.
3. **Retrieval.** A lexical (edismax) and a vector (`knn_text_to_vector`) query run against the chunks of the
   current site and language, filtered by the visitor's access. `LexicalQueryBuilder` adds `qf`, `mm` and the `boost`
   function of `RelevanceBoost`; stop words and synonyms come from the analyzers of the core. Reciprocal Rank Fusion
   in PHP merges the lists and multiplies each score with the same boost factor. Changes: `add-hybrid-retrieval`,
   `tune-retrieval`.
4. **Chat.** `ChatbotMiddleware` answers `POST <language base>/_chatbot/ask` before the page resolver: it validates
   the body, applies the rate limit and hands typed values to `ChatService`. With a history, the chat model first
   returns JSON (`{"question", "route": "content"}`, schema passed as Ollama's `format`); then retrieval, the
   grounded prompt and the streamed answer follow. `NdjsonStream` is a `SelfEmittableStreamInterface`, so TYPO3
   emits and flushes every line as it is produced. Change: `add-chat-endpoint`.
5. **Frontend.** `ChatbotClient.js` is a single ES module without dependencies that posts a question, parses the
   NDJSON stream and emits events. `<solr-chatbot>` (`SolrChatbotElement.js`, with `WidgetLabels.js` and
   `WidgetStyles.js`) is a native custom element with shadow DOM on top of it. The site set's TypoScript adds one
   of them to `page` with `type="module"`, depending on `solrChatbot.frontend.loadMode`; the element gets its
   endpoint, limits and XLIFF labels as attributes. TypeScript sources are in `Build/Sources/TypeScript/`, compiled
   1:1 by `tsc` into `Resources/Public/JavaScript/`, and committed. Change: `add-frontend-client`.

The extension depends only on TYPO3 core and EXT:solr, and works in Composer and classic mode.

### Chunk sources

`ChunkSourceRegistry` collects every `ChunkSourceInterface` service through the tag the interface carries. Pages use
the source of the site setting `solrChatbot.chunking.pageSource`; records use the source of the `chatbot` block of
their index queue configuration, read by `RecordChunkMappingFactory` from the TypoScript of the item's site. A record
without that block gets no chunks.

- `renderedHtml` reads the HTML `CapturedPageHtml` took from the page rendering, through `ChunkExtractor`.
- `contentElements` and the related content elements of `recordFields` go through `ContentElementReader`, which
  selects `tt_content` with explicit visibility restrictions and `FrontendGroupRestriction`, and overlays through
  `PageRepository`. The user groups of a page document variant come from the `frontend.user` aspect EXT:solr sets for
  the variant; for a record, `recordFields` reads its related elements once per group of its `access` value
  `r:<fe_group>` and keeps those every visitor the record admits sees.
- `ChunkIndexer` dispatches `ModifyContentElementTextEvent` per text and `AfterChunkDocumentsCreatedEvent` per
  document list, sizes the texts, removes the stale chunks of the document and writes the new ones.

`Tests/Functional/Feasibility` pins the EXT:solr and core behaviour these sources rely on.

### Cost of the vectors

Measured by `Tests/Integration/Feasibility/IndexGrowthTest.php` with Solr 10.0.0, Ollama and `embeddinggemma:300m`
(768 dimensions) on a GitHub Actions runner without GPU, for 200 chunks:

| Per chunk | Measured |
| :--- | :--- |
| Index growth without vector (short chunk text, title, ids) | 161 bytes |
| Index growth of the vector | 3,093 bytes |
| Embedding time during indexing | 0.105 s |

The vector costs about its raw size, 768 × 4 bytes. With only 200 chunks the HNSW graph is small; on larger indexes
expect a few hundred bytes more per chunk for the graph. Lucene reads vectors and graph through memory-mapped
files, so they need operating system page cache rather than Java heap: for fast vector queries, plan free RAM of
about the vector size of the index.

Example: a site with 1,000 pages and 10 chunks per page has 10,000 chunks, about 31 MB of vectors plus the graph,
and a full reindex spends about 18 minutes on embeddings with a CPU-only Ollama.

## OpenSpec workflow

All functional work is driven by OpenSpec in `openspec/`: `specs/` holds the implemented behaviour, `changes/` the
proposed and in-progress changes. Read section 2 of [AGENTS.md](AGENTS.md) for the rules and the merge criteria.

## Build and test setup

Nothing runs on the host: no PHP, Composer, PHPUnit, PHPStan, npm or Node.js. Everything runs in containers
through `Build/Scripts/runTests.sh`, with Podman or Docker (`-b <docker|podman>`; Podman is preferred when
available). Run `Build/Scripts/runTests.sh -h` for the complete help.

### Suites

Select a suite with `-s <suite>`; `unit` is the default.

| Suite | Purpose |
| :--- | :--- |
| `acceptance` | Playwright acceptance tests against a Composer instance with this extension |
| `acceptancePrepare` | Build the acceptance instance and start the web server only, for manual testing |
| `buildJs` | Compile the TypeScript sources 1:1 into `Resources/Public/JavaScript` |
| `cgl` | Check and fix the code style of all PHP files (`-n` for a dry run) |
| `checkBom` | Check that UTF-8 files contain no BOM |
| `checkExceptionCodes` | Find duplicate exception codes and exceptions without code |
| `checkIntegrityXliff` | Check the XLIFF label files |
| `checkRst` | Check the headline adornments of the `.rst` files |
| `checkTestMethodsPrefix` | Check that no test method starts with `test` |
| `clean`, `cleanCache`, `cleanRenderedDocumentation`, `cleanTests` | Remove cache, test and documentation files |
| `composer` | `composer` with all remaining arguments; end the options of the script with `--` |
| `composerInstall`, `composerUpdate`, `composerValidate` | The matching Composer commands |
| `functional` | PHP functional tests with the shared WireMock server |
| `integration` | PHP integration tests against Solr 10.0 and Ollama |
| `lintJs` | Lint and type check the TypeScript sources |
| `lintPhp` | PHP linting |
| `lintTypoScript` | TypoScript linting |
| `npm`, `npmInstall` | `npm` and `npm ci` in `Build/` |
| `openspecGate` | Validate the OpenSpec changes and specs; fail on changes implemented but not archived |
| `phpstan`, `phpstanGenerateBaseline` | Static analysis; regenerate the baseline |
| `renderDocumentation` | Render `Documentation/` with the official rendering container, failing on every warning |
| `unit` | PHP unit tests |
| `unitRandom` | PHP unit tests in random order (`-o <number>` for a seed) |
| `unitJs` | TypeScript unit tests of the client with the Node test runner |

### Options

| Option | Meaning |
| :--- | :--- |
| `-b <docker\|podman>` | Container environment |
| `-d <sqlite\|mariadb\|mysql\|postgres>` | DBMS of the functional tests (default `sqlite`) |
| `-i <version>` | DBMS version (MariaDB 10.4 to 11.8, MySQL 8.0 to 8.4, PostgreSQL 10 to 18) |
| `-a <mysqli\|pdo_mysql>` | Database driver for MySQL and MariaDB |
| `-p <8.2\|8.3\|8.4\|8.5>` | PHP version (default 8.2) |
| `-x`, `-y <port>` | Send Xdebug information to the IDE, optionally on another port |
| `-n` | Dry run for `cgl` |
| `-u` | Update the core testing images and remove dangling volumes |

Examples:

```bash
Build/Scripts/runTests.sh -s unit
Build/Scripts/runTests.sh -s functional -d postgres -i 17 -p 8.5
Build/Scripts/runTests.sh -s cgl -n
```

### Frontend tests

The client is tested by `unitJs`: `Build/tests/javascript/*.test.ts` are compiled together with the sources by
`Build/tsconfig.test.json` into `.Build/tests/javascript` and run with `node --test`. They talk to a real HTTP
server started per test (`ChatServer`), which streams its answer in separate network chunks. The widget and the
loading modes are covered by `Build/tests/playwright/e2e/widget.spec.ts` in the `acceptance` suite, whose instance
has a site per loading mode: `http://web/` (widget), `http://web/client/` and `http://web/none/`.

### Shared WireMock server

Third-party HTTP APIs (Ollama, Solr) are tested over real HTTP against a WireMock server that the runner starts for
the `functional` suite. Its mappings and files live in `Build/mocks/wiremock`. The runner passes the base URL to the
tests as the environment variable `MOCK_BASE_URL`. Tests skip when it is unset, reset the mock in every test, select
stubs by request content and assert outgoing requests through the journal.

## Definition of green

The lanes that must have passed before a change is done are listed in section 3 of [AGENTS.md](AGENTS.md). A
skipped lane is reported as skipped.

### Required checks

GitHub Actions runs every lane, including `openspec gate`, on every pull request. The branch protection of `main`
requires a pull request, a linear history and these checks; the repository only allows rebase merges:

- `code quality with core v14`
- `all tests with core v14 (8.2)`
- `all tests with core v14 (8.5)`
- `integration tests with core v14`
- `acceptance tests with core v14`
- `lint and build JavaScript`
- `render documentation`
- `openspec gate`
