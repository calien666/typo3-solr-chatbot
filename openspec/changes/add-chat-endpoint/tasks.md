# Tasks

## 1. Configuration

- [x] 1.1 Site settings: chat model, system prompt, "no answer" text, maximum question length, maximum history
      turns, rate limit, Ollama timeout; `ChatConfigurationFactory` building a `ChatConfiguration`, with unit tests
      first

## 2. Prompt and stream building (unit tested)

- [x] 2.1 Unit tests, then `PromptBuilder` (grounding rules, numbered sources, history)
- [ ] 2.2 Unit tests, then the NDJSON event encoder

## 3. Ollama client

- [ ] 3.1 Functional tests against WireMock: streamed chat, standalone question rewrite, connection failure
      mid-stream, timeout
- [ ] 3.2 Implement `ChatClientInterface` and `OllamaChatClient`

## 4. Chat service and endpoint

- [ ] 4.1 Functional tests for `ChatService`: grounded answer, no-context short circuit, follow-up resolution,
      visitor isolation, no storage
- [ ] 4.2 Implement `ChatService`
- [ ] 4.3 Functional tests for `ChatbotMiddleware`: routing per site and language, disabled site, method, input
      validation, rate limit
- [ ] 4.4 Implement `ChatbotMiddleware` and its registration

## 5. Command and status

- [ ] 5.1 `CommandTester` tests, then `solr-chatbot:ask`
- [ ] 5.2 Functional tests, then the chat model status check

## 6. Integration and acceptance

- [ ] 6.1 Integration test against Solr 10.0 and Ollama: question about a fixture page returns an answer citing it
- [ ] 6.2 Acceptance test: tokens arrive before `done` through the web server (no buffering)

## 7. Documentation

- [ ] 7.1 `INTEGRATOR.md`: the HTTP contract, all event types, error codes, rate limit, proxy settings for
      streaming; `Documentation/`: settings as `confval`

## 8. Completion

- [ ] 8.1 All lanes of the AGENTS.md definition of green pass, including `integration` and `acceptance`
- [ ] 8.2 `openspec validate add-chat-endpoint --strict` passes
- [ ] 8.3 Archive with `openspec archive add-chat-endpoint --yes` and commit the result
