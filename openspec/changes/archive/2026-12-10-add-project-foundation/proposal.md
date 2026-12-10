# Proposal

## Why

AGENTS.md makes tests, a container-only toolchain and the OpenSpec merge gate mandatory, but none of the tooling
exists yet. No functional change can be implemented, tested or merged until the extension skeleton, the test
runner and CI are in place.

## What Changes

- Extension skeleton for `calien/solr-chatbot` / `solr_chatbot`: `composer.json` (no `ext_emconf.php`), `LICENSE`
  (GPL-2.0-or-later), `.editorconfig`, `Configuration/Services.yaml`, an empty site set
  `Configuration/Sets/SolrChatbot/`, documentation skeleton (`README.md`, `INTEGRATOR.md`, `DEVELOPER.md`,
  `Documentation/`).
- `Build/Scripts/runTests.sh` with the suites AGENTS.md requires: `composer`, `composerInstall`, `composerUpdate`,
  `cgl`, `lintPhp`, `phpstan`, `phpstanGenerateBaseline`, `unit`, `functional` (`-d sqlite|mariadb|mysql|postgres`,
  `-p <php>`), `checkExceptionCodes`, `checkBom`, `checkIntegrityXliff`, `checkRst`, `checkTestMethodsPrefix`,
  `lintTypoScript`, `npm`, `npmInstall`, `lintJs`, `buildJs`, `renderDocumentation`, `integration`, `acceptance`,
  `openspecGate`.
- A shared WireMock container started by the runner for functional tests (`MOCK_BASE_URL`).
- An integration environment started by the runner: Solr 10.0 with the EXT:solr 14 configset and the
  `language-models` module enabled, plus Ollama with a small embedding and chat model.
- `openspecGate`: runs a pinned OpenSpec CLI in a container and fails when
  - `openspec validate --all --strict` fails,
  - `openspec validate --archived` fails,
  - any change outside `openspec/changes/archive/` has all of its tasks checked (implemented but not archived).
- GitHub Actions workflows running every lane of the AGENTS.md definition of green, the built-assets check and the
  OpenSpec gate on every pull request against `main`.

## Capabilities

### New Capabilities

None. This change only adds tooling (`skip_specs: true`).

### Modified Capabilities

None.

## Impact

- New files only; no runtime behaviour.
- Out of scope: any chatbot functionality, publishing to Packagist or TER (Tailor and TER still read an
  `ext_emconf.php`; a release change has to generate one), release automation.
