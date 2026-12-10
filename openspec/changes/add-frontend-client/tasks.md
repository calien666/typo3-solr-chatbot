# Tasks

## 1. Client

- [ ] 1.1 TypeScript unit tests (run through `runTests.sh`) for the NDJSON parser, including split lines
- [ ] 1.2 Implement the NDJSON parser
- [ ] 1.3 Tests for asking, history, clearing, errors and cancellation, then `ChatbotClient`

## 2. Widget

- [ ] 2.1 Acceptance tests (Playwright) for the widget scenarios: rendering as text, sources, keyboard use, live
      region, theming
- [ ] 2.2 Implement `<solr-chatbot>`

## 3. Loading modes

- [ ] 3.1 Site setting for the loading mode and site set TypoScript including the modules as `type="module"`
- [ ] 3.2 Acceptance tests for the three loading modes, including a page that uses only the client

## 4. Build

- [ ] 4.1 `buildJs` produces the committed files unchanged; `lintJs` passes

## 5. Documentation

- [ ] 5.1 `INTEGRATOR.md`: using the client in a custom UI (plain JavaScript example), loading modes, theming
      variables and parts

## 6. Completion

- [ ] 6.1 All lanes of the AGENTS.md definition of green pass, including `acceptance`
- [ ] 6.2 `openspec validate add-frontend-client --strict` passes
- [ ] 6.3 Archive with `openspec archive add-frontend-client --yes` and commit the result
