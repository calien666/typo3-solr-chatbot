# frontend-client Specification

## Purpose

A dependency-free JavaScript module that talks to the chat endpoint, so integrators can build any user interface
on top of it without the default widget.

## Requirements

### Requirement: No runtime dependencies

The client SHALL be a single ES module without runtime dependencies on any library.

#### Scenario: Import in a plain page

- **WHEN** a page imports the client module with `<script type="module">` and no other script
- **THEN** the client can send a question and receive an answer

### Requirement: Asking a question

The client SHALL send a question together with the stored history to the configured endpoint URL and emit an event
for every object of the response stream.

#### Scenario: Streamed answer

- **WHEN** the endpoint streams three `token` objects, one `sources` object and `done`
- **THEN** the client emits three `token` events in order, one `sources` event and one `done` event

#### Scenario: Notice

- **WHEN** the endpoint streams a `notice` object before `done`
- **THEN** the client emits a `notice` event with its text, the `done` event carries the notice, and the stored
  answer keeps it

#### Scenario: Unknown object type

- **WHEN** the endpoint streams an object of a type the client does not know
- **THEN** the client ignores it and emits no error

#### Scenario: Stream split across network chunks

- **WHEN** a JSON line of the stream arrives split across two network chunks
- **THEN** the client emits exactly one event for that line

### Requirement: Conversation history

The client SHALL keep the conversation in `sessionStorage`, send at most the configured number of recent turns
with each question, and allow clearing the conversation.

#### Scenario: Follow-up question

- **WHEN** a visitor asks a second question after a completed answer
- **THEN** the request contains the first question and its answer as history

#### Scenario: Clearing

- **WHEN** the conversation is cleared
- **THEN** the next request contains an empty history

### Requirement: Errors and cancellation

The client SHALL emit an `error` event for HTTP errors (including 400, 404, 429 and 503 with the `Retry-After`
value) and stream `error` objects, and SHALL allow cancelling a running request.

#### Scenario: Rate limited

- **WHEN** the endpoint answers with status 429 and `Retry-After: 30`
- **THEN** the client emits an `error` event with the code `rate_limited` and the retry delay 30

#### Scenario: Busy

- **WHEN** the endpoint answers with status 503, `Retry-After: 10` and the error `busy`
- **THEN** the client emits an `error` event with the code `busy` and the retry delay 10

#### Scenario: Cancel

- **WHEN** a running request is cancelled
- **THEN** the request is aborted, no further `token` events are emitted and the partial answer is not stored in
  the history

### Requirement: Progress status

The client SHALL emit a `status` event with the `code` of every `status` object of the response stream, so a user
interface can show what the endpoint is doing before the first token arrives.

#### Scenario: Status before the answer

- **WHEN** the endpoint streams the `status` objects `searching` and `writing` before the first `token`
- **THEN** the client emits two `status` events with these codes, in order, before the first `token` event

#### Scenario: Status is not part of the answer

- **WHEN** an answer with `status` objects is complete
- **THEN** neither the `done` event nor the stored answer contains the status
