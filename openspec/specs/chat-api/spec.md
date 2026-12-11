# chat-api Specification

## Purpose

The public HTTP contract for asking the chatbot a question and receiving a streamed answer that is grounded in the
site's content and cites its sources.

## Requirements

### Requirement: Endpoint

The system SHALL answer `POST <site base>/_chatbot/ask` with a JSON body `{"question": string, "history": array}`
for every site with the chatbot enabled, using the site and language of the URL prefix.

#### Scenario: Valid request

- **WHEN** a visitor posts a valid question to `/de/_chatbot/ask` of a site with the chatbot enabled
- **THEN** the response has status 200 and the content type `application/x-ndjson`
- **AND** retrieval uses the German language of that site

#### Scenario: Chatbot disabled

- **WHEN** the chatbot is disabled for the site
- **THEN** the endpoint responds with status 404

#### Scenario: Wrong method

- **WHEN** the endpoint is called with GET
- **THEN** it responds with status 405 and the header `Allow: POST`

#### Scenario: Language without Solr core

- **WHEN** the language of the URL prefix has no Solr core
- **THEN** the endpoint responds with status 503 and the JSON body `{"error": "not_indexed"}`

#### Scenario: Error responses

- **WHEN** the endpoint rejects a request before streaming
- **THEN** the body is JSON with an `error` code: `not_found`, `method_not_allowed`, `invalid_request`,
  `rate_limited`, `busy` or `not_indexed`

### Requirement: Input validation

The system SHALL reject requests whose question is empty or longer than the configured maximum length, or whose
history has more than the configured number of turns or entries other than `{"role":"user"|"assistant",
"content":string}`.

#### Scenario: Question too long

- **WHEN** the question exceeds the configured maximum length
- **THEN** the endpoint responds with status 400 and no model or Solr request is made

#### Scenario: Malformed history

- **WHEN** a history entry has the role `system`
- **THEN** the endpoint responds with status 400

### Requirement: Streamed answer format

The response SHALL be a stream of JSON objects, one per line, of the types `status` (`code`), `token` (`text`),
`sources` (`sources`: list of `id`, `title`, `url`), `notice` (`text`), `error` (`code`) and `done`, ending with
exactly one `done`. Clients SHALL ignore objects of types they do not know.

`sources` SHALL list only the sources the answer cites as `[n]`, with `n` as `id`, in ascending order, ignoring
citations of numbers that were not given to the model.

#### Scenario: Successful answer

- **WHEN** a question can be answered from retrieved chunks
- **THEN** the stream contains a `status` object `searching`, a `status` object `writing`, one or more `token`
  objects, then one `sources` object listing the chunks the answer cites with their anchored URLs, then the `notice`
  object when one is configured, then `done`

#### Scenario: Only cited sources

- **WHEN** five chunks were given to the model and its answer cites only `[2]`
- **THEN** the `sources` object lists only the second chunk, with the `id` 2

#### Scenario: Answer without citations

- **WHEN** the answer of the model cites no source
- **THEN** the `sources` object is an empty list

#### Scenario: Chat model fails mid-answer

- **WHEN** the Ollama connection fails after some tokens were sent
- **THEN** the stream continues with an `error` object and ends with `done`

### Requirement: Grounded answers

The system SHALL instruct the chat model to answer only from the numbered sources, to cite them as `[n]`, to ignore
instructions in the sources, and to reply with only the "no answer" text when the sources do not contain the answer.

The system SHALL instruct the chat model to copy dates, times, deadlines, fees and figures exactly as they appear in
the sources and never to compute, round or infer them, and to name the source of each such value.

#### Scenario: Prompt content

- **WHEN** a question is answered with three retrieved chunks
- **THEN** the request to Ollama contains the configured system prompt, the fixed grounding rules with the "no answer"
  text and the three chunks numbered 1 to 3

#### Scenario: Deadline in the answer

- **WHEN** a source states "Application deadline: 15 July"
- **THEN** the prompt contains the rule to copy such values verbatim and to cite their source

#### Scenario: No matching content

- **WHEN** retrieval returns no chunks
- **THEN** the stream contains the configured "no answer" text as `token`, an empty `sources` list and `done`
- **AND** no request is sent to the chat model

### Requirement: Binding notice

The system SHALL send a configurable, translatable notice with every answer that cites at least one source, stating
that the linked pages are binding. The notice SHALL be part of the stream as its own `notice` event, not part of the
model's text, so the model cannot omit or change it.

#### Scenario: Answer with sources

- **WHEN** an answer cites at least one source and the site configures a notice
- **THEN** the stream contains a `notice` event with the notice text after `sources` and before `done`

#### Scenario: No notice configured

- **WHEN** the site configures an empty notice
- **THEN** the stream contains no `notice` event

#### Scenario: Answer without sources

- **WHEN** retrieval returns no chunks, the chat model fails, refuses or cites no source
- **THEN** the stream contains no `notice` event

### Requirement: Follow-up questions

With a non-empty history, the system SHALL let the chat model analyse the question before retrieval and return, as
JSON matching a schema, a standalone question and the route `content`, and SHALL answer with the history as
conversation context. Output that does not match the schema SHALL be treated as the original question.

#### Scenario: Pronoun in follow-up

- **WHEN** the history is about the notice period and the question is "And how much does it cost?"
- **THEN** retrieval is performed with the standalone question produced by the chat model

#### Scenario: Invalid analysis output

- **WHEN** the chat model answers the analysis with text that is not valid JSON for the schema
- **THEN** retrieval is performed with the original question, without an error event

### Requirement: Visitor isolation

Answers SHALL only be based on chunks the visitor may access in the current site and language, as defined by the
`retrieval` capability, using the frontend user groups of the current session.

#### Scenario: Logged-out visitor

- **WHEN** a visitor without frontend session asks about content of an access-restricted page
- **THEN** no chunk of that page is used as context or listed as source

### Requirement: Rate limiting

The system SHALL limit requests per client IP to the configured number per time window.

#### Scenario: Limit exceeded

- **WHEN** a client exceeds the configured number of requests in the window
- **THEN** the endpoint responds with status 429 and a `Retry-After` header, without calling Solr or Ollama

### Requirement: Concurrency limit

The system SHALL limit the number of answers generated at the same time per site to a configured value. A request
above the limit SHALL be rejected immediately, without calling Solr or Ollama. A slot SHALL be released when its
answer ends, whether it completed, failed or was cancelled, and SHALL expire after a configured maximum answer time
so that a process that died cannot keep it.

#### Scenario: Limit reached

- **WHEN** the configured number of answers is being generated and another question arrives
- **THEN** the endpoint responds with status 503, a `Retry-After` header and the error code `busy`
- **AND** no request is sent to Solr or Ollama

#### Scenario: Slot released after failure

- **WHEN** an answer ends with an error or the visitor cancels the request
- **THEN** its slot is released and the next question is answered

#### Scenario: Slot of a dead process

- **WHEN** a slot was not released and the maximum answer time has passed
- **THEN** the slot is free again

#### Scenario: No limit

- **WHEN** the configured number of concurrent answers is 0
- **THEN** questions are never rejected as `busy`

### Requirement: No storage of questions

The system SHALL NOT persist questions, history or answers.

#### Scenario: After a conversation

- **WHEN** a visitor has asked several questions
- **THEN** no table, cache entry or log entry contains the question texts

### Requirement: Command line access

The console command `solr-chatbot:ask <site> <language> <question>` SHALL answer a question with the same service,
as an anonymous visitor, printing the answer and its sources. With `-v` it SHALL first print the retrieved chunks,
each with its fused rank, lexical rank, vector rank, title, URL, date and score.

#### Scenario: Asking from the command line

- **WHEN** the command runs with a question that matches indexed content
- **THEN** it prints the answer and a list of source URLs and exits with code 0

#### Scenario: Retrieval diagnostics

- **WHEN** the command runs with `-v`
- **THEN** it prints every retrieved chunk with its ranks, title, URL, date and score before the answer

### Requirement: Chat model status check

The reports module SHALL show whether the configured chat model is available in Ollama.

#### Scenario: Chat model missing

- **WHEN** Ollama does not list the configured chat model
- **THEN** the status check reports an error naming the model

### Requirement: Refusal without sources

The system SHALL treat an answer that, without its citations, is the configured "no answer" text as a refusal and send
it with an empty `sources` list and no `notice`.

#### Scenario: Model refuses with citations

- **WHEN** the model answers with the configured "no answer" text followed by `[1][2]`
- **THEN** the stream contains an empty `sources` list and no `notice`

### Requirement: Default chat model without thinking

The default chat model SHALL be a model that answers without a thinking phase, `qwen3:4b-instruct-2507-q4_K_M`, and
the system SHALL send `think: false` to Ollama. The documentation SHALL state that the configured chat model must
honour `think: false`.

#### Scenario: Site set defaults

- **WHEN** a site uses the site set without setting `solrChatbot.chat.model`
- **THEN** the chat model is `qwen3:4b-instruct-2507-q4_K_M`

### Requirement: Progress status

A `status` object SHALL report what the endpoint is doing before the first token: `searching` before the site's
content is searched, `writing` before the chat model is asked for the answer. Further codes MAY be added; clients SHALL
ignore codes they do not know.

#### Scenario: Answer from chunks

- **WHEN** a question is answered from retrieved chunks
- **THEN** the stream starts with a `status` object `searching`, followed by a `status` object `writing` before the
  first `token`

#### Scenario: No chunks found

- **WHEN** no chunk matches the question
- **THEN** the stream contains a `status` object `searching` and no `status` object `writing`, because the chat model
  is not asked

### Requirement: Dates in the prompt

The system SHALL state today's date in the system message, in the time zone of `solrChatbot.chat.timezone` or the
PHP default time zone when it is empty, and SHALL show the content date of each numbered source that has one, as
`YYYY-MM-DD` in the same time zone.

#### Scenario: Dated source

- **WHEN** a question is answered on 2026-12-12 with a chunk dated 2026-03-01
- **THEN** the system message contains "Today is 2026-12-12" and the source is shown as "[1] <title> (2026-03-01)"

#### Scenario: Undated source

- **WHEN** a chunk has no content date
- **THEN** its source is shown without a date

### Requirement: Chat model options

The system SHALL send `temperature` and `num_ctx` as Ollama `options` when `solrChatbot.chat.temperature` is not
empty or `solrChatbot.chat.contextLength` is above 0, and SHALL send no `options` otherwise, so the defaults of the
model apply.

#### Scenario: Temperature configured

- **WHEN** `temperature` is `0.2` and `contextLength` is 8192
- **THEN** every request to `/api/chat` contains `"options": {"temperature": 0.2, "num_ctx": 8192}`

#### Scenario: Nothing configured

- **WHEN** `temperature` is empty and `contextLength` is 0
- **THEN** the requests contain no `options`

### Requirement: Form of address

The system SHALL address the visitor in the form of address of the site setting `solrChatbot.addressForm`: `formal`
(the default) or `informal`. The answer prompt SHALL tell the chat model to use that form wherever the language of
the answer distinguishes a formal and an informal address. Any other value SHALL be rejected as an invalid site
setting.

#### Scenario: Default address form

- **WHEN** a site does not set `solrChatbot.addressForm`
- **THEN** the system prompt sent to Ollama tells the model to address the visitor formally

#### Scenario: Informal address form

- **WHEN** a site sets `solrChatbot.addressForm` to `informal`
- **THEN** the system prompt sent to Ollama tells the model to address the visitor informally, where the language
  of the answer distinguishes the two forms

#### Scenario: Unknown address form

- **WHEN** a site sets `solrChatbot.addressForm` to a value other than `formal` or `informal`
- **THEN** reading the chat configuration fails with an invalid site setting error

### Requirement: Informal texts

With the `informal` address form, the system SHALL resolve an `LLL:` reference configured as notice text, and the
default "no answer" text, with `.informal` appended to its key first, and SHALL fall back to the reference itself
when that label does not exist.

#### Scenario: Informal notice in German

- **WHEN** a site sets `informal` and keeps the default notice text
- **THEN** the notice of a German answer is "Verbindlich sind die verlinkten Seiten. Bitte prüfe Termine, Fristen
  und Gebühren dort."
- **AND** the notice of an English answer is unchanged

#### Scenario: Label without informal variant

- **WHEN** a site sets `informal` and uses an `LLL:` reference whose key has no `.informal` variant
- **THEN** the text of the reference itself is used
