# chat-api Delta

## MODIFIED Requirements

### Requirement: Streamed answer format

The response SHALL be a stream of JSON objects, one per line, of the types `token` (`text`), `sources`
(`sources`: list of `id`, `title`, `url`), `notice` (`text`), `error` (`code`) and `done`, ending with exactly one
`done`. Clients SHALL ignore objects of types they do not know.

The `sources` object SHALL list only the sources the answer cites as `[n]`, each with its number `n` as `id`, in
ascending order. Citations of numbers that were not given to the model SHALL be ignored.

#### Scenario: Successful answer

- **WHEN** a question can be answered from retrieved chunks
- **THEN** the stream contains one or more `token` objects, then one `sources` object listing the chunks the answer
  cites with their anchored URLs, then the `notice` object when one is configured, then `done`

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

## ADDED Requirements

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
