# chat-api Delta

## MODIFIED Requirements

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

## ADDED Requirements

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
