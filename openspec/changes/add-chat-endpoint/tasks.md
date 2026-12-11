# Tasks

## 1. Configuration

- [x] 1.1 Site settings: chat model, system prompt, "no answer" text, maximum question length, maximum history
      turns, rate limit, Ollama timeout; `ChatConfigurationFactory` building a `ChatConfiguration`, with unit tests
      first

## 2. Prompt and stream building (unit tested)

- [x] 2.1 Unit tests, then `PromptBuilder` (grounding rules, numbered sources, history)
- [x] 2.2 Unit tests, then the NDJSON event encoder

## 3. Ollama client

- [x] 3.1 Functional tests against WireMock: streamed chat, standalone question rewrite, connection failure
      mid-stream, timeout
- [x] 3.2 Implement `ChatClientInterface` and `OllamaChatClient`

## 4. Chat service and endpoint

- [x] 4.1 Functional tests for `ChatService`: grounded answer, no-context short circuit, follow-up resolution,
      visitor isolation, no storage
- [x] 4.2 Implement `ChatService`
- [x] 4.3 Functional tests for `ChatbotMiddleware`: routing per site and language, disabled site, method, input
      validation, rate limit
- [x] 4.4 Implement `ChatbotMiddleware` and its registration

## 5. Command and status

- [x] 5.1 `CommandTester` tests, then `solr-chatbot:ask`
- [x] 5.2 Functional tests, then the chat model status check

## 6. Integration and acceptance

- [x] 6.1 Integration test against Solr 10.0 and Ollama: question about a fixture page returns an answer citing it
- [x] 6.2 Acceptance test: tokens arrive before `done` through the web server (no buffering)

## 7. Documentation

- [x] 7.1 `INTEGRATOR.md`: the HTTP contract, all event types, error codes, rate limit, proxy settings for
      streaming; `Documentation/`: settings as `confval`

## 8. Binding information and peak load

- [x] 8.1 Unit tests, then the verbatim and citation rules for dates, deadlines, fees and figures in `PromptBuilder`
- [x] 8.2 Unit tests, then the `notice` event in the NDJSON encoder; site setting `solrChatbot.chat.noticeText`
      with the translated default; functional tests for the notice scenarios
- [ ] 8.3 Site settings `solrChatbot.concurrency.maximumAnswers` and `solrChatbot.concurrency.maximumAnswerTime`
      with unit tests of the configuration factory first
- [ ] 8.4 Functional tests for the concurrency scenarios (limit reached without Solr or Ollama requests, slot
      released after failure and cancel, expiry, no limit), then the limiter and its use in the middleware
- [ ] 8.5 `INTEGRATOR.md` and `Documentation/`: the `notice` event and the `busy` error in the HTTP contract, the new
      settings as `confval`, sizing Ollama for peak load

## 9. Completion

- [ ] 9.1 All lanes of the AGENTS.md definition of green pass, including `integration` and `acceptance`
- [ ] 9.2 `openspec validate add-chat-endpoint --strict` passes
- [ ] 9.3 Archive with `openspec archive add-chat-endpoint --yes` and commit the result
