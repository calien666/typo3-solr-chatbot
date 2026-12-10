# Tasks

## 1. Unreachable cores

- [x] 1.1 Functional test with one unreachable core next to a working one, then a dedicated exception in
      `ModelStoreClient` and the command continuing with the remaining cores

## 2. Core without model

- [x] 2.1 Integration test proving that Solr 10.0 refuses to store a model under an existing name
- [x] 2.2 Functional tests for a refused and an unreachable upload after the old model was removed, then a dedicated
      exception whose message names the core and asks to repeat the upload

## 3. Completion

- [x] 3.1 All lanes of the AGENTS.md definition of green pass, including `integration`
- [x] 3.2 `openspec validate fix-model-upload-failures --strict` passes
- [x] 3.3 Archive with `openspec archive fix-model-upload-failures --yes` and commit the result
