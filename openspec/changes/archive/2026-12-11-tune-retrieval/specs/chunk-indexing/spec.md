# chunk-indexing Delta

## ADDED Requirements

### Requirement: Content date of a chunk

Every chunk document SHALL carry the date of its content as Solr date in `chunkDate_dateS`, read from the page or
record in the default language: for a page its `lastUpdated` date, else its `SYS_LASTCHANGED`; for a record the
column named in the `dateField` of its mapping. A Unix timestamp of 0, an empty value and a zero date mean that there
is no date; a chunk without a date SHALL have no `chunkDate_dateS`.

#### Scenario: Page with a "last updated" date

- **WHEN** a page with `lastUpdated` 2026-03-01 and a later `SYS_LASTCHANGED` is chunked
- **THEN** every chunk of the page has `chunkDate_dateS` 2026-03-01

#### Scenario: Page without a "last updated" date

- **WHEN** a page with `lastUpdated` 0 is chunked
- **THEN** every chunk of the page has its `SYS_LASTCHANGED` as `chunkDate_dateS`

#### Scenario: News record

- **WHEN** a record of a mapping with `dateField = datetime` is chunked
- **THEN** every chunk of the record has the record's `datetime` as `chunkDate_dateS`

#### Scenario: Record without a date field

- **WHEN** a record of a mapping without `dateField` is chunked
- **THEN** its chunks have no `chunkDate_dateS`

### Requirement: Date field of a record mapping

A record mapping SHALL accept `plugin.tx_solr.index.queue.<name>.chatbot.dateField`, the column of the record that
holds the date of its content, as Unix timestamp or as `date`/`datetime` column.

#### Scenario: Date field configured

- **WHEN** the chatbot block of an index queue configuration sets `dateField = datetime`
- **THEN** the mapping of that configuration has the date field `datetime`
