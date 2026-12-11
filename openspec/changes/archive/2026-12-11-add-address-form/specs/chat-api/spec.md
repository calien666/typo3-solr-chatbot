# Delta for chat-api

## ADDED Requirements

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
