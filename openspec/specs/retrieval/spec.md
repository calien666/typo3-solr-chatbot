# retrieval Specification

## Purpose

Find the chunks that best match a visitor's question, restricted to the current site, language and the content the
visitor is allowed to see.

## Requirements

### Requirement: Isolation filters on every query

Every retrieval query SHALL be restricted to chunk documents (`isChatbotChunk_boolS:true`) of the current site
(`siteHash`) in the core of the current language, and to documents the visitor may access according to
`{!typo3access}` with the visitor's frontend user groups.

#### Scenario: Anonymous visitor

- **WHEN** an anonymous visitor asks a question whose best match is a chunk of an access-restricted page
- **THEN** that chunk is not part of the result

#### Scenario: Logged-in visitor

- **WHEN** a visitor in the group allowed to see that page asks the same question
- **THEN** that chunk can be part of the result

#### Scenario: Other site in the same core

- **WHEN** two sites share a Solr core and a visitor of site A asks a question
- **THEN** the result contains no chunk of site B

#### Scenario: Only chunks

- **WHEN** a question matches a page document and its chunks
- **THEN** the result contains chunk documents only

### Requirement: Lexical and vector retrieval

The system SHALL run a lexical query (edismax) and a vector query
(`{!knn_text_to_vector model=language-models f=vector topK=<n>}`) with the same filters for each question.

Every retrieved chunk SHALL carry its record type and its content date.

#### Scenario: Exact term

- **WHEN** the question contains an article number that occurs verbatim in one chunk
- **THEN** that chunk is part of the result

#### Scenario: Paraphrase

- **WHEN** the question paraphrases a chunk without sharing its words
- **THEN** that chunk is part of the result

### Requirement: Reciprocal Rank Fusion

The system SHALL fuse both result lists with Reciprocal Rank Fusion (score = Σ 1 / (k + rank), k configurable,
default 60), multiply each score with the chunk's boost factor, drop results below the configured minimum score and
return at most the configured number of chunks, ordered by score. Every result SHALL carry its rank in each list it
was found in.

#### Scenario: Chunk in both lists

- **WHEN** a chunk is ranked 1st lexically and 3rd by vector similarity and no boost is configured
- **THEN** its fused score is 1/61 + 1/63 and it ranks above a chunk found by only one query at rank 1
- **AND** it carries the lexical rank 1 and the vector rank 3

#### Scenario: Same chunk for several user groups

- **WHEN** both lists contain copies of the same chunk from the page documents of several frontend user groups
  (same URL and content)
- **THEN** the result contains that chunk once, scored with its best rank in each list

#### Scenario: Limit

- **WHEN** the fusion yields more chunks than the configured limit
- **THEN** only the configured number of chunks with the highest fused scores is returned

### Requirement: Degradation without vectors

When the vector query fails, the system SHALL return the lexical results alone and log the failure.

#### Scenario: Embedding model unavailable

- **WHEN** Solr answers the vector query with an error
- **THEN** the retrieval returns the filtered lexical results and logs a warning

#### Scenario: No match at all

- **WHEN** neither query returns a chunk above the minimum score
- **THEN** the retrieval returns an empty result

### Requirement: Configurable lexical query

The lexical query SHALL search the question in the query fields of `solrChatbot.retrieval.queryFields` (default
`title^2 content`) with the analyzers of the core, which alone remove stop words, and SHALL send the minimum match of
`solrChatbot.retrieval.minimumMatch` when it is not empty. The vector query SHALL use the whole question.

#### Scenario: Tuned lexical query

- **WHEN** the question is "Was gibt es Neues auf der Website?" with the default settings
- **THEN** the lexical query sends the question unchanged with `qf=title^2 content` and the default minimum match
- **AND** the vector query searches the whole question

### Requirement: Recency boost

The system SHALL multiply the score of a chunk with `(1 - w) + w / (1 + age / halfLife)`, with the recency weight `w`
of `solrChatbot.retrieval.recencyWeight` (0 to 1, 0 switching it off), the age in days between now and the content
date in either direction and the half-life of `solrChatbot.retrieval.recencyHalfLife`, in the lexical query as edismax
`boost` function and in the fusion.

#### Scenario: Chunk without date

- **WHEN** a chunk has no content date and the recency weight is 0.3
- **THEN** its score is multiplied by 0.7

#### Scenario: Recent and old chunk

- **WHEN** two chunks have the same fused rank score, one dated today and one dated two half-lives ago, with weight 0.5
- **THEN** the score of the recent chunk is multiplied by 1 and the score of the old one by 2/3

#### Scenario: Recency switched off

- **WHEN** the recency weight is 0
- **THEN** the lexical query has no recency function and the fusion leaves the scores unchanged

### Requirement: Type boost

The system SHALL multiply the boost factor of a chunk with the boost of its record type, configured as `<type>:<factor>`
entries in `solrChatbot.retrieval.typeBoosts`, in the lexical query and in the fusion. Types without an entry SHALL
keep the factor 1.

#### Scenario: News above pages

- **WHEN** `typeBoosts` is `tx_news_domain_model_news:1.5`
- **THEN** the lexical query multiplies the score of news chunks by 1.5 and the fusion does the same

### Requirement: Validated retrieval settings

The system SHALL reject query fields that are not a list of field names with optional numeric weights, a minimum
match with other characters than digits, `<`, `-`, `%` and spaces, type boosts that are not `<type>:<positive number>`,
a recency weight outside 0 to 1 and a half-life below 1 day.

#### Scenario: Local parameters in the query fields

- **WHEN** `queryFields` is `title} {!lucene`
- **THEN** building the retrieval settings fails with an invalid site setting error
