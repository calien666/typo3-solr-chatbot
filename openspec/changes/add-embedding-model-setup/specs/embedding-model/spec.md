# Spec Delta

## Purpose

Provide an Ollama embedding model to Solr 10.0's `language-models` module for every core of a site, and report
whether the embedding setup is usable.

## ADDED Requirements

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
core configured for the given site, replacing an existing `language-models` model.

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

### Requirement: Vectors for chunks without changing the site search

The system SHALL let Solr create vectors for documents indexed by EXT:solr while the site search keeps its
configured query type.

#### Scenario: Indexing a page

- **WHEN** EXT:solr indexes a page of a site with the chatbot enabled
- **THEN** the documents are sent through the `textToVector` update chain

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
