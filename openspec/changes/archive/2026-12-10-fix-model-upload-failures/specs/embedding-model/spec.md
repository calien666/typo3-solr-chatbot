## MODIFIED Requirements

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
