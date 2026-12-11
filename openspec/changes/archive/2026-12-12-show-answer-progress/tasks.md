# Tasks

## 1. Stream

- [x] 1.1 Unit tests, then a `status` event in `StreamEventEncoder`
- [x] 1.2 Functional tests, then `ChatService` sending `searching` before retrieval and `writing` before the chat
      model is asked

## 2. Client

- [x] 2.1 JavaScript tests, then a `status` event of `ChatbotClient`

## 3. Widget

- [x] 3.1 Acceptance tests, then the status label in the pending answer, announced once per status, with labels in
      the language of the page
- [x] 3.2 Acceptance tests, then scrolling the message list: question to the top on send, following the answer
      until the question would leave the top edge, keeping the position when the answer is complete, and the last
      question after a reload
- [x] 3.3 Acceptance tests, then a spinner next to the status label: a part with size and colour properties, still
      for reduced motion, gone with the first token, an error or stop

## 4. Documentation

- [x] 4.1 `INTEGRATOR.md` and `Documentation/`: the `status` event, its codes, the new labels and the spinner
