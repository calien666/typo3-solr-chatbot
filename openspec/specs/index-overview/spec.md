# index-overview Specification

## Purpose

A backend view of what was indexed for the chatbot: the page documents and chunks of a page, and the chunk coverage of
a site, read-only and bounded.

## Requirements

### Requirement: Module inside EXT:solr's search module

The system SHALL register a backend module "Chatbot chunks" with EXT:solr's module `searchbackend` as parent, using
its page tree, rendered without Extbase in the core module layout with a docheader.

#### Scenario: Module menu

- **WHEN** a backend user with access to EXT:solr's search module opens it
- **THEN** "Chatbot chunks" is listed next to EXT:solr's submodules

#### Scenario: Page without read access

- **WHEN** the user selects a page they may not read
- **THEN** the module shows no page documents and no chunks

### Requirement: Chunks of a page

For a selected page and language the system SHALL list every page document of the page in the core of that language,
and for each page document its chunks with link anchor, heading path and text length, paginated by 50 chunks.

#### Scenario: Page with a group-restricted content element

- **WHEN** a page with a public content element and one restricted to a frontend user group was indexed
- **THEN** the module lists two page documents with their access values, each with its own chunks

#### Scenario: Page document without chunks

- **WHEN** a page document has no chunks
- **THEN** the module says so for that page document and names the setting for content element detection

#### Scenario: Page not indexed

- **WHEN** the selected page has no page document in the core of the selected language
- **THEN** the module says that the page is not indexed in that language

### Requirement: Chunk coverage of a site

For a selected site root page the system SHALL show per Solr core of the site the number of page documents, chunks,
page documents without chunks, and SHALL list the page documents without chunks of the selected language, paginated
by 20.

#### Scenario: Site with pages without chunks

- **WHEN** 3 of 40 page documents of the site in a core have no chunk
- **THEN** the counts for that core show 40 page documents and 3 without chunks, and the list shows those 3 pages

### Requirement: Bounded queries

Every Solr query of the module SHALL request a bounded number of rows, and the module SHALL never write to Solr or
the database.

#### Scenario: Site with many pages

- **WHEN** a site has 5000 page documents without chunks
- **THEN** one page of the list shows 20 of them and every query sent requests at most 50 rows
