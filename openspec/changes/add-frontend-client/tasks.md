# Tasks

## 1. Client

- [x] 1.1 TypeScript unit tests (run through `runTests.sh`) for the NDJSON parser, including split lines
- [x] 1.2 Implement the NDJSON parser
- [x] 1.3 Tests for asking, history, clearing, errors and cancellation, then `ChatbotClient`

## 2. Widget

- [x] 2.1 Acceptance tests (Playwright) for the widget scenarios: rendering as text, sources, keyboard use, live
      region, theming
- [x] 2.2 Implement `<solr-chatbot>`

## 3. Loading modes

- [x] 3.1 Site setting for the loading mode and site set TypoScript including the modules as `type="module"`
- [x] 3.2 Acceptance tests for the three loading modes, including a page that uses only the client

## 4. Build

- [x] 4.1 `buildJs` produces the committed files unchanged; `lintJs` passes

## 5. Documentation

- [x] 5.1 `INTEGRATOR.md`: using the client in a custom UI (plain JavaScript example), loading modes, theming
      variables and parts

## 6. Accessibility, notice and busy endpoint

- [x] 6.1 Client tests for the `notice` event and the `busy` error, then the client
- [x] 6.2 Acceptance tests for the notice below the sources and the `busy` message with the question kept, then the
      widget and its labels in English and German
- [ ] 6.3 Acceptance tests for the accessibility scenarios, including an axe-core scan (`@axe-core/playwright` in
      the acceptance suite only, not in the shipped assets), then what the widget still lacks
- [ ] 6.4 `INTEGRATOR.md` and `Documentation/`: what the widget guarantees for an accessibility statement, the
      integrator's responsibility for the contrast of custom colours and for focus styles, the notice

## 7. Completion

- [ ] 7.1 All lanes of the AGENTS.md definition of green pass, including `acceptance`
- [ ] 7.2 `openspec validate add-frontend-client --strict` passes
- [ ] 7.3 Archive with `openspec archive add-frontend-client --yes` and commit the result
