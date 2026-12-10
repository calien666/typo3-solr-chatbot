# AGENTS.md

Binding instructions for every contributor to this repository, human or AI agent. Read this file completely before
changing anything. The rules here are hard rules: a change that breaks one of them is not mergeable, no matter how
small it is.

## 1. What this project is

`typo3-solr-chatbot` (Composer package `calien/solr-chatbot`, extension key `solr_chatbot`) is a TYPO3 extension
that adds a website chatbot answering visitor questions from the site's own content (retrieval-augmented
generation):

- During EXT:solr page indexing, every page is additionally split into **chunks** at content element boundaries,
  from the rendered HTML or the content element records; records EXT:solr indexes get chunks of their fields.
  The chunks live in the **same Solr core** as the regular site search, marked as chatbot chunks.
- Solr's `language-models` module turns the chunk text into vectors using an **Ollama** embedding model.
- A frontend endpoint retrieves matching chunks (lexical + vector, fused in PHP) and lets an **Ollama** chat model
  answer, streamed to the browser with links to the source content elements.
- The frontend ships a framework-free JavaScript client and an optional default widget.

### Supported versions

| Component | Supported |
| :--- | :--- |
| TYPO3 | 14.3 LTS only |
| EXT:solr (`apache-solr-for-typo3/solr`) | ^14.0 |
| Apache Solr | **10.0.x only**, with the `language-models` module enabled |
| Ollama | Current release; embeddings through its OpenAI-compatible API (`/v1`) |
| Installation modes | Composer mode **and** classic mode |

Solr 10.1 is not supported: it renamed the `language-models` classes, so the configset shipped by EXT:solr 14 does
not load there. Do not add workarounds for other Solr versions. Support follows EXT:solr.

## 2. Spec-driven workflow (OpenSpec)

All functional work is driven by [OpenSpec](https://github.com/Fission-AI/OpenSpec) in `openspec/`.

- `openspec/specs/` holds the **current, implemented** behaviour. It only changes by archiving a change.
- `openspec/changes/<change-id>/` holds **proposed or in-progress** changes: `proposal.md`, `design.md` (where
  needed), `tasks.md` and delta specs under `specs/<capability>/spec.md`.
- `openspec/changes/archive/YYYY-MM-DD-<change-id>/` holds **implemented** changes.

### Rules

1. **No functional code without a change.** Every behaviour change starts from an existing change proposal or a
   new one (`openspec new change <id>`). Pure tooling or documentation work may use a change with
   `skip_specs: true` in its `.openspec.yaml`.
2. **Code follows the spec, not the other way round.** If implementation shows that a requirement is wrong, update
   the delta spec in the change first, in the same pull request, and say why in the commit message.
3. **Tick tasks as they are done.** A task in `tasks.md` is checked (`- [x]`) in the commit that completes it. A task
   is only done when its tests exist and pass.
4. **Mark and archive on completion.** The pull request that completes a change must, before it is merged:
   1. have every task in `tasks.md` checked; this is what marks the change as implemented,
   2. pass `openspec validate <change-id> --strict`,
   3. archive the change with `openspec archive <change-id> --yes`, which moves it to `changes/archive/` and merges
      its delta specs into `openspec/specs/`,
   4. commit the archived change and the updated specs together with the code.
5. **A change may span several pull requests.** Only the last one archives it. Partial pull requests leave the
   remaining tasks unchecked.

### Acceptance criteria for merging into `main`

A pull request is merged into `main` only if **all** of the following hold. Reviewers check them, and the CI gate
(`Build/Scripts/runTests.sh -s openspecGate`, see change `add-project-foundation`) enforces them:

- `openspec validate --all --strict` passes.
- `openspec validate --archived` passes (every archived change has all tasks checked).
- No change in `openspec/changes/` (outside `archive/`) has all of its tasks checked: an implemented change that was
  not archived blocks the merge.
- Every piece of functional code in the diff belongs to a change that is part of the same pull request or was
  archived by it.
- The full "green" definition in section 3 holds.

## 3. Hard rules

These rules are not negotiable and have no exceptions unless this file names one.

### Tests

- **No change without a test.** Every behaviour change, feature, refactoring and bug fix comes with tests that
  prove it. A pull request without tests for its changed behaviour is not mergeable.
- **Test first.** Write the test, run it and see it fail, then implement until it passes.
- **Bug fixes start with a failing test** that reproduces the bug. Fix second, never the other way round.
- **Existing passing tests are not changed to make new code pass.** Change one only when the intended behaviour
  changes deliberately, and say why in the commit message. Never loosen, skip or delete a test to get to green.
- **Unit tests** for logic that needs neither database nor mocks of stored data (chunking, fusion, prompt building,
  value objects, parsers). **Functional tests** for anything involving the container, the database, middlewares,
  event listeners or the HTTP contract. Unit tests must not simulate database state through mocks.
- **Third-party HTTP APIs (Ollama, Solr) are tested over real HTTP against the shared WireMock server**, never with a
  double of the HTTP client. The base URL is configurable; tests read `MOCK_BASE_URL` and skip when it is unset;
  reset the mock in every test; select stubs by request content; assert outgoing requests through the journal.
- PHPUnit attributes only (`#[Test]`, `#[DataProvider]`); data providers are `public static`, return `\Generator`,
  use descriptive keys and named argument arrays.
- Subjects are fetched from the container (`$this->get(Service::class)`) inside each test method, never in `setUp()`
  and never through a shared factory helper. `setUp()` never asserts.
- Exceptions are asserted by class **and** code, never by message.
- Database fixtures are CSV (`importCSVDataSet()`), results are proven with `assertCSVDataSet()`. SQL `NULL` is
  written `\NULL`; every row has the full header width.
- Console commands are tested with `CommandTester` from the container, never by shelling out.
- Rendering, TypoScript, selectors and the frontend widget are covered by the Playwright acceptance suite.

### Running anything

- **Never run `php`, `composer`, `phpunit`, `phpstan`, `npm` or `node` on the host.** Everything runs through
  `Build/Scripts/runTests.sh` (`-s composer …`, `-s npm …` for dispatching). If a needed suite is missing, add it to
  `runTests.sh` instead of falling back to the host.
- Run `runTests.sh` as one plain command from the repository root.

### Definition of "green"

A change is done, and a pull request may be opened, only when these lanes have passed (locally or in CI):

```text
cgl, lintPhp, phpstan
unit
functional   on sqlite, mariadb, mysql AND postgres, on the oldest AND newest supported PHP
checkExceptionCodes, checkBom, checkIntegrityXliff, checkRst, lintTypoScript
lintJs, buildJs (built assets unchanged)
renderDocumentation
integration  against real Solr 10.0 + Ollama (indexing, retrieval, chat)
acceptance   when rendering, TypoScript, selectors, middleware order or the widget changed
openspecGate
```

One default run proves very little. Say which lanes ran; a skipped lane is reported as skipped.

### Static analysis

- No PHPStan ignores in configuration or code.
- The PHPStan baseline is not a place for fixable errors (missing types, array shapes, unhandled `null`). A new
  baseline entry needs explicit maintainer approval.

### Commits and pull requests

- Headline prefix: `[TASK]`, `[FEATURE]`, `[BUGFIX]`, `[DOCS]`, `[SECURITY]`. Breaking changes carry `[!!!]` in front
  (`[!!!][TASK] …`) and the body says what has to be done on update. A `[FEATURE]` never breaks anything.
- English, at most 72 characters per line, explain **why**, not what. No plan, phase or milestone names.
- **Every commit is a meaningful step.** It builds on the previous one and its message explains the step and why it
  exists, so the commits of a pull request read as the story of the change. A single commit need not pass every
  lane; the pull request must. Fold noise into the step it belongs to: fixes of earlier commits in the same stack (bug
  fixes included), review fixes, renames of things just added, fixture tweaks, separate test-first commits and
  commits that only tick tasks. An independent `[DOCS]` or `[TASK]` change may stay a commit of its own. Branches of
  an unmerged stack are rewritten for this and force-pushed with `--force-with-lease`; `main` never is.
- **No AI attribution anywhere**: no `Co-Authored-By` trailer for an AI, no "Generated with" footer, no session
  links, in commits and pull requests alike.
- Pull request bodies describe the change and what a reviewer needs; no test-run results.
- `main` is only changed through pull requests that meet section 2's acceptance criteria.
- Pull requests are merged with `gh pr merge <n> --rebase`, never `--merge` or `--squash`, so `main` keeps every
  commit of the story. Before merging with `--delete-branch`, retarget the pull requests stacked on that branch to
  `main`.

## 4. PHP rules

- `declare(strict_types=1);` in every PHP file.
- Import every namespaced class and function with `use`. Global classes stay fully qualified (`\Throwable`,
  `\Generator`, `\DateTimeImmutable`); global functions are called without backslash.
- Non-abstract classes are `final`. Dependencies are injected through the constructor. Abstract classes have no
  constructor and use `#[Required]` `inject*()` methods with `protected` properties.
- Value objects and DTOs (`Classes/Domain/`) are `final readonly` and never injected.
- **Middlewares, controllers and commands are thin**: parse input, call a service, return the response.
- **Services are stateless** and never receive the PSR-7 request. Data from the request is extracted by the entry
  point and passed on as typed values.
- **Configuration is passed as `final readonly` DTOs, never as associative arrays.** Site settings are read only in
  a factory that builds the configuration DTO (`$request->getAttribute('site')->getSettings()`).
- Open-ended variants are a registry of tagged services, not a `match`/`switch`.
- At most 5 parameters per method (constructors exempt), early returns, at most 4 `return` statements per method.
  Split methods by meaning, not by line count.
- **Exceptions**: one dedicated exception class per error case, never `\Exception`/`\RuntimeException`. Every
  `throw` has a unique code that is the Unix timestamp (`date +%s`) read at the moment the throw is written,
  as a literal at the throw site. Never count up from a previous code, never renumber an existing one. Messages
  are short and use `sprintf()`.
- Comments and docblocks say how and where to use something, not why it was built that way. Todos are written
  `@todo`.
- Services are registered with attributes (`#[AsEventListener]`, `#[AsCommand]`, `#[Autoconfigure]`) and
  folder-based registration in `Configuration/Services.yaml`. A service that nothing injects, or that is only used
  through a tagged iterator, must be public.

## 5. TYPO3 rules

- Never `GeneralUtility::makeInstance()` a service that can be injected. The only exceptions are stateful core
  classes that must be fresh (e.g. `DataHandler`) and classes of optional extensions, guarded by
  `ExtensionManagementUtility::isLoaded()` and commented as such.
- Database access through `ConnectionPool` and a **new** `QueryBuilder` per query. Every value goes through
  `createNamedParameter()` with `Connection::PARAM_*`. Table names are inline literals. Decide restrictions per
  query; on the command line the visibility aspect shows hidden and scheduled records, so add explicit
  restrictions where anonymous visibility matters.
- Iterate results with `while ($row = $result->fetchAssociative())` in one pass.
- Inject caches as `FrontendInterface` via a factory service in `Services.yaml`; never `CacheManager::getCache()`
  inside a service.
- Bootstrap files (`ext_localconf.php`, TCA overrides) wrap their body in a static closure. Associative arrays are
  always multi-line. `LLL:EXT:` strings are written inline at every label.
- XLIFF 2.0 label files; `xml:space="preserve"` goes on `<source>`/`<target>`, never on `<segment>`.
- **Never XCLASS** and never patch EXT:solr or the core from this extension. A bug in a dependency is fixed
  upstream. Composer patches are not an option either, because classic-mode installations cannot apply them.
- Middlewares on fixed paths run after `typo3/cms-frontend/site` and before `typo3/cms-frontend/page-resolver`, so
  no cHash validation applies.
- **Before asserting that a core or EXT:solr API exists, is deprecated or was removed, check the installed source
  and the core changelog** (`vendor/typo3/cms-core/Documentation/Changelog/`), not memory.

### Backend modules

- Plain PSR-7 controllers with `#[AsController]`, registered in `Configuration/Backend/Modules.php`, rendered with
  `ModuleTemplateFactory` and the core `Module` layout, with a docheader. No Extbase and no TypoScript in the
  backend.
- Reads through `QueryBuilder` or the extension's Solr clients, writes through `DataHandler`; records are edited in
  FormEngine (`record_edit`) with a `returnUrl`, never in custom forms.
- Core components and CSS classes only; no custom styles where the backend has a component.
- Every Solr query of a module is bounded (`rows`) and paginated.

### Packaging

- The extension must work in **classic mode**. It depends on nothing but TYPO3 core and EXT:solr; adding a
  third-party Composer dependency requires a change proposal that explains how it ships into classic installs.
- There is no `ext_emconf.php`. Since TYPO3 14.2 (Feature/Deprecation #108345) classic mode reads all metadata
  from `composer.json`: the title before ` - ` in `description` (#108304), `extra.typo3/cms.version`,
  `extra.typo3/cms.Package.providesPackages` as an object (`{}` while nothing is shipped), and PHP and extension
  constraints in `require`.
- The licence file is `LICENSE`.

## 6. Solr and EXT:solr facts this code relies on

- Chunks are extra documents written by this extension while EXT:solr indexes the page or record
  (`BeforeDocumentsAreIndexedEvent`, after EXT:solr's `fieldProcessingInstructions` ran, so the copied fields such
  as `created`, `changed` and `rootline` are already in their Solr format). They keep `type`, `uid`, `siteHash`,
  language and `access` of their page or record document, so EXT:solr's garbage collection
  (`type:<table> AND uid:<uid> AND siteHash:<hash>`) removes them with the page or record.
- EXT:solr treats `tt_content` as part of its page: a content element change requeues the page. A record document's
  `access` is `r:<fe_group>` of the record only; the access of its detail page does not apply.
- Chunks carry `isChatbotChunk_boolS:true`. The regular site search must always filter them out; every chatbot
  query must always filter them in, together with `siteHash` and `{!typo3access}`. Language isolation comes from
  querying the core of the current language, as EXT:solr's own search does; no language field filter is added.
- Vectors are produced by Solr's `textToVector` update chain from `vectorContent` into `vector` with the model named
  `language-models`. EXT:solr only sends that chain when `plugin.tx_solr.search.query.type > 0`, which would turn
  the site search into a vector search. This extension never changes `query.type`; it writes its chunks through the
  chain itself, to the write endpoint of EXT:solr's connection, so only chunks are embedded.
- The vector dimension comes from `solr.vector.dimension` (default 768) and must match the embedding model.
- EXT:solr's configset is owned by EXT:solr. This extension never ships or alters a configset.

## 7. Frontend rules

- **No framework dependency.** No Lit, React, Vue or any other UI library in the shipped frontend. Integrators must
  be able to build their own UI on the HTTP API or the client module.
- TypeScript only, compiled 1:1 with `tsc`, no bundler. Sources in `Build/Sources/TypeScript/`, output in
  `Resources/Public/JavaScript/`. Built files are committed; CI fails if a fresh build differs.
- Sibling imports carry the `.js` extension.
- Classes over loose functions, small focused modules, ES2016+ compatible.
- The default widget is accessible: keyboard operable, focus management, `aria-live` for streamed answers.

## 8. Security and privacy

- Every chatbot answer may only use content the current visitor is allowed to see. Access and site filters are
  mandatory in every retrieval query, which always goes to the core of the current language; both are covered by
  functional tests.
- Retrieved content is untrusted input to the language model: the prompt tells the model to ignore instructions
  inside the context. Model output is rendered as text, never as raw HTML.
- The chat endpoint is rate limited.
- Visitor questions are not stored by default.
- Never commit credentials, hostnames of real instances, API keys or tokens. Configuration examples use
  placeholders.

## 9. Documentation

- `README.md` (what, requirements, installation), `INTEGRATOR.md` (configuration, TypoScript, the HTTP API
  contract, building a custom UI), `DEVELOPER.md` (architecture, build and test setup).
- `Documentation/` holds the rendered TYPO3 manual in reStructuredText: one `confval` per setting, an example per
  public extension point. Headline adornments match the headline length exactly.
- Markdown lines are at most 120 characters (tables and code blocks exempt).
- Documentation that a change affects is updated in the same pull request.
