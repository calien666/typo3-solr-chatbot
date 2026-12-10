# Developer guide

For contributors. The binding rules are in [AGENTS.md](AGENTS.md); this file describes how the pieces fit
together and how to build and test.

## Architecture

The extension is a retrieval-augmented generation pipeline on top of EXT:solr:

1. **Indexing.** EXT:solr indexes a page. The extension adds chunks, one or more per content element, as extra
   Solr documents of the same page in `BeforePageDocumentIsProcessedForIndexingEvent`. Chunks keep `type=pages`,
   the page `uid`, `siteHash`, language and `access`, so EXT:solr's garbage collection removes them with the
   page. They carry `isChatbotChunk_boolS:true`. Change: `add-chunk-indexing`.
2. **Embedding.** Solr's `textToVector` update chain turns `vectorContent` into `vector` with the model named
   `language-models`, which reaches Ollama through its OpenAI-compatible API. Change:
   `add-embedding-model-setup`.
3. **Retrieval.** A lexical (edismax) and a vector (`knn_text_to_vector`) query run against the chunks of the
   current site and language, filtered by the visitor's access. Reciprocal Rank Fusion in PHP merges the lists.
   Change: `add-hybrid-retrieval`.
4. **Chat.** A PSR-15 middleware answers `POST <site base>/_chatbot/ask` with an NDJSON stream; a chat service
   builds the prompt and streams the Ollama answer. Change: `add-chat-endpoint`.
5. **Frontend.** A framework-free TypeScript client and an optional default widget. Change:
   `add-frontend-client`.

The extension depends only on TYPO3 core and EXT:solr, and works in Composer and classic mode.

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

### Shared WireMock server

Third-party HTTP APIs (Ollama, Solr) are tested over real HTTP against a WireMock server that the runner starts for
the `functional` suite. Its mappings and files live in `Build/mocks/wiremock`. The runner passes the base URL to the
tests as the environment variable `MOCK_BASE_URL`. Tests skip when it is unset, reset the mock in every test, select
stubs by request content and assert outgoing requests through the journal.

## Definition of green

The lanes that must have passed before a change is done are listed in section 3 of [AGENTS.md](AGENTS.md). A
skipped lane is reported as skipped.

### Required checks

GitHub Actions runs every lane, including `openspec gate`, on every pull request. Branch protection is not
available for the private repository, so no check is enforced by GitHub yet: reviewers check that all lanes passed.
Once the repository is public, a ruleset for `main` makes these checks required:

- `code quality with core v14`
- `all tests with core v14 (8.2)`
- `all tests with core v14 (8.5)`
- `integration tests with core v14`
- `acceptance tests with core v14`
- `lint and build JavaScript`
- `render documentation`
- `openspec gate`
