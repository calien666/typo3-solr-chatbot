# Tasks

## 1. Feasibility

- [x] 1.1 Integration test against Solr 10.0: whether `vector:[* TO *]` counts the chunks with a vector; record the
      outcome in `design.md`

## 2. Solr reads

- [x] 2.1 Functional tests against WireMock for the page view queries (page documents, chunks per page document,
      pagination, row limits), then `IndexOverviewClient` and its DTOs
- [x] 2.2 Functional tests against WireMock for the site counts and the paginated list, then the site view reads

## 3. Module

- [x] 3.1 Functional test that the module is registered below `searchbackend`, then `Configuration/Backend/Modules.php`
- [x] 3.2 Functional tests for the controller (page view, site view, no page access, page not indexed), then the
      controller, templates and labels
- [x] 3.3 Functional test, then the link from `ChunkCoverageStatus` to the module

## 4. Integration and acceptance

- [x] 4.1 Integration test against Solr 10.0: the page view lists the chunks of an indexed page per page document
- [x] 4.2 Acceptance test: open the module in EXT:solr's search module, select a page, switch the language

## 5. Documentation and rules

- [x] 5.1 `AGENTS.md`: the backend module rules from `design.md`
- [x] 5.2 `INTEGRATOR.md` and `Documentation/`: the module described in text, and an FAQ entry linking to it

## 6. Completion

- [x] 6.1 All lanes of the AGENTS.md definition of green pass, including `integration` and `acceptance`
- [x] 6.2 `openspec validate add-index-overview-module --strict` passes
- [x] 6.3 Archive with `openspec archive add-index-overview-module --yes` and commit the result
