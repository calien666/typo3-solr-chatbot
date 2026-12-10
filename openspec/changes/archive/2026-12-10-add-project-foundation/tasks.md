# Tasks

## 1. Extension skeleton

- [x] 1.1 Create `composer.json` for `calien/solr-chatbot` (`extra.typo3/cms.extension-key` `solr_chatbot`,
      `typo3/cms-core ^14.3`, `apache-solr-for-typo3/solr ^14.0`, PSR-4 autoload, dev requirements for testing
      and analysis)
- [x] 1.2 Put the classic-mode metadata into `composer.json` instead of an `ext_emconf.php` (title in
      `description`, `extra.typo3/cms.version`, `providesPackages` object); a unit test guards it
- [x] 1.3 Add `LICENSE`, `.editorconfig`, `.gitignore`, `Configuration/Services.yaml` with folder-based registration
- [x] 1.4 Add the empty site set `Configuration/Sets/SolrChatbot/` (`config.yaml`, `settings.definitions.yaml`)
- [x] 1.5 Add `README.md`, `INTEGRATOR.md`, `DEVELOPER.md` and the `Documentation/` skeleton

## 2. Test runner

- [x] 2.1 Create `Build/Scripts/runTests.sh` with TYPO3 14 only, PHP switch `-p`, DBMS switch `-d`, no TTY
      requirement, and the code-quality suites (`cgl`, `lintPhp`, `phpstan`, `phpstanGenerateBaseline`)
- [x] 2.2 Add PHPUnit configurations for unit and functional tests with `failOnDeprecation`, `failOnWarning`,
      `failOnNotice` and `failOnRisky`; prove both suites run with one placeholder test each
- [x] 2.3 Add the integrity suites (`checkExceptionCodes`, `checkBom`, `checkIntegrityXliff`, `checkRst`,
      `checkTestMethodsPrefix`, `lintTypoScript`) and prove each fails on a deliberately broken sample
- [x] 2.4 Add the shared WireMock container and `MOCK_BASE_URL` for functional tests; prove a sample test skips
      without it and passes with it
- [x] 2.5 Add the `npm`, `npmInstall`, `lintJs` and `buildJs` suites (`tsc` 1:1, no bundler)
- [x] 2.6 Add `renderDocumentation` (`--fail-on-log`)
- [x] 2.7 Add the `integration` suite: Solr 10.0 with the EXT:solr 14 configset and `language-models` enabled,
      Ollama with a pinned embedding and chat model; prove a sample test can reach both
- [x] 2.8 Add the `acceptance` suite (Playwright) with a minimal TYPO3 instance
- [x] 2.9 Add `openspecGate` with a pinned OpenSpec CLI; prove it fails for an unarchived change whose tasks are
      all checked, for an archived change with unchecked tasks and for an invalid spec, and passes otherwise

## 3. Continuous integration

- [x] 3.1 Add GitHub Actions workflows for every lane of the AGENTS.md definition of green, including the PHP and
      DBMS matrix
- [x] 3.2 Add the built-assets check (fresh `buildJs`, then fail on `git status --porcelain` differences)
- [x] 3.3 Run `openspecGate` on every pull request against `main`. Making it and the other CI lanes required
      checks is deferred until the repository is public, see `DEVELOPER.md`

## 4. Completion

- [x] 4.1 All lanes of the AGENTS.md definition of green pass in CI
- [x] 4.2 `openspec validate add-project-foundation --strict` passes
- [x] 4.3 Archive with `openspec archive add-project-foundation --yes --skip-specs` and commit the result
