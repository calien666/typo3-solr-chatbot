# Tasks

## 1. Fusion (unit tested)

- [x] 1.1 Unit tests for the fusion scenarios, then `ReciprocalRankFusion`
- [x] 1.2 Site settings and `RetrievalConfigurationFactory` building a `RetrievalConfiguration` (result count,
      minimum score, k, vector topK), with unit tests first

## 2. Retrieval service

- [ ] 2.1 Functional tests against WireMock asserting the exact filters of both outgoing Solr queries
      (chunks only, `siteHash`, core per language, `{!typo3access}` with the visitor's groups)
- [ ] 2.2 Functional tests for degradation (vector query error) and empty results
- [ ] 2.3 Implement `RetrievalService` using EXT:solr's connection manager

## 3. Integration

- [ ] 3.1 Integration tests against Solr 10.0 with indexed fixture pages: exact term, paraphrase, access
      restriction, two sites in one core

## 4. Completion

- [ ] 4.1 All lanes of the AGENTS.md definition of green pass, including `integration`
- [ ] 4.2 `openspec validate add-hybrid-retrieval --strict` passes
- [ ] 4.3 Archive with `openspec archive add-hybrid-retrieval --yes` and commit the result
