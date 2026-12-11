# chat-api Delta

## MODIFIED Requirements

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

## ADDED Requirements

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
