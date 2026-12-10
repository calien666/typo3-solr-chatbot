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

The system SHALL run a lexical query (edismax over `title` and `content`) and a vector query
(`{!knn_text_to_vector model=language-models f=vector topK=<n>}`) with the same filters for each question.

#### Scenario: Exact term

- **WHEN** the question contains an article number that occurs verbatim in one chunk
- **THEN** that chunk is part of the result

#### Scenario: Paraphrase

- **WHEN** the question paraphrases a chunk without sharing its words
- **THEN** that chunk is part of the result

### Requirement: Reciprocal Rank Fusion

The system SHALL fuse both result lists with Reciprocal Rank Fusion (score = Σ 1 / (k + rank), k configurable,
default 60), drop results below the configured minimum score and return at most the configured number of chunks,
ordered by fused score.

#### Scenario: Chunk in both lists

- **WHEN** a chunk is ranked 1st lexically and 3rd by vector similarity
- **THEN** its fused score is 1/61 + 1/63 and it ranks above a chunk found by only one query at rank 1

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
