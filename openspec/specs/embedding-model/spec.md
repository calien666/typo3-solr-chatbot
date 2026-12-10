# embedding-model Specification

## Purpose

Provide an Ollama embedding model to Solr 10.0's `language-models` module for every core of a site, and report
whether the embedding setup is usable.

## Requirements

### Requirement: Model definition for the Solr model store

The system SHALL build a model definition named `language-models` using the class
`dev.langchain4j.model.openai.OpenAiEmbeddingModel`, with `baseUrl` set to the configured Ollama URL followed by
`/v1`, `modelName` set to the configured embedding model, and a non-empty placeholder `apiKey`.

#### Scenario: Definition from site settings

- **WHEN** the site settings configure the Ollama URL `http://ollama:11434` and the embedding model
  `embeddinggemma`
- **THEN** the definition has the name `language-models`, the class
  `dev.langchain4j.model.openai.OpenAiEmbeddingModel`, `baseUrl` `http://ollama:11434/v1` and `modelName`
  `embeddinggemma`

#### Scenario: Trailing slash in the Ollama URL

- **WHEN** the configured Ollama URL ends with a slash
- **THEN** the `baseUrl` contains no double slash before `v1`

### Requirement: Uploading the model to every core of a site

The console command `solr-chatbot:model:upload` SHALL upload the model definition to the model store of every Solr
core configured for the given site, replacing an existing `language-models` model. A failure at one core SHALL NOT
stop the upload to the remaining cores.

#### Scenario: Site with two languages

- **WHEN** the command runs for a site with Solr cores for German and English
- **THEN** both cores contain the model `language-models` with the current definition

#### Scenario: Existing model is replaced

- **WHEN** a core already contains a model named `language-models` with another embedding model
- **THEN** the existing model is removed and the new definition is uploaded
- **AND** the command output states that a full reindex is required

#### Scenario: Model store not available

- **WHEN** a core does not provide the model store endpoint because the `language-models` module is not enabled
- **THEN** the command fails with a non-zero exit code naming the affected core

#### Scenario: Core not reachable

- **WHEN** one core of the site cannot be reached
- **THEN** the command names that core, uploads the model to the remaining cores and exits with a non-zero code

#### Scenario: Upload fails after the old model was removed

- **WHEN** the old model was removed from a core and storing the new definition fails
- **THEN** the command exits with a non-zero code and states that the named core has no model now and the upload
  must be repeated

### Requirement: Vectors only for documents the extension writes

The system SHALL write its own documents to Solr through the `textToVector` update chain, using the write
connection EXT:solr configured for the site and language, and SHALL NOT change `plugin.tx_solr.search.query.type`.
Documents written by EXT:solr itself SHALL NOT be sent through the chain.

#### Scenario: Writing documents

- **WHEN** the extension writes documents to a Solr core
- **THEN** the update request carries `update.chain=textToVector`
- **AND** it uses the host, path and credentials of EXT:solr's write connection for that core

#### Scenario: Indexing a page with EXT:solr

- **WHEN** EXT:solr indexes a page of a site whose site search uses `query.type = 0`
- **THEN** the page document has no vector

#### Scenario: Searching on the site

- **WHEN** a visitor uses the regular site search
- **THEN** the search runs with the query type configured for the site search, not as a vector search

### Requirement: Setup status checks

The system SHALL provide status checks in the TYPO3 reports module for the embedding setup of each site with the
chatbot enabled.

#### Scenario: Unsupported Solr version

- **WHEN** a Solr core reports a version other than 10.0.x
- **THEN** the status check reports an error naming the found version

#### Scenario: Ollama not reachable

- **WHEN** the configured Ollama URL does not answer
- **THEN** the status check reports an error

#### Scenario: Embedding model missing in Ollama

- **WHEN** Ollama does not list the configured embedding model
- **THEN** the status check reports an error naming the model

#### Scenario: Dimension mismatch

- **WHEN** the configured embedding model returns vectors whose length differs from the dimension of the `vector`
  field in Solr
- **THEN** the status check reports an error naming both dimensions

#### Scenario: Working setup

- **WHEN** Solr is 10.0.x, Ollama answers, the embedding model exists and the dimensions match
- **THEN** all embedding status checks report OK
