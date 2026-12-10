# chunk-indexing Specification

## Purpose

Create, update and remove chatbot chunks in the Solr index together with the pages they come from, one or more
chunks per content element.

## Requirements

### Requirement: Chunks are created while EXT:solr indexes a page

When EXT:solr indexes a page of a site with the chatbot enabled, the system SHALL write chunk documents for the
content elements rendered inside the page's `TYPO3SEARCH_begin`/`TYPO3SEARCH_end` markers.

#### Scenario: Page with three text elements

- **WHEN** a page with three content elements of sufficient length is indexed
- **THEN** the index contains the page document and three chunk documents for this page and language

#### Scenario: Content outside the search markers

- **WHEN** a content element is rendered outside the `TYPO3SEARCH_begin`/`TYPO3SEARCH_end` markers
- **THEN** no chunk is created for it

#### Scenario: Chatbot disabled for the site

- **WHEN** a page of a site with the chatbot disabled is indexed
- **THEN** no chunk documents are added

### Requirement: Chunks inherit visibility from their page

Every chunk document SHALL carry the same `type`, `uid`, `siteHash`, language, `access` and rootline as the page
document it was created from.

#### Scenario: Access-restricted page

- **WHEN** a page restricted to a frontend user group is indexed
- **THEN** each of its chunk documents has the same `access` value as the page document

#### Scenario: Translated page

- **WHEN** the German translation of a page is indexed
- **THEN** its chunk documents are written to the German core with the German page document's language

### Requirement: Chunk document content

Every chunk document SHALL carry `isChatbotChunk_boolS:true`, the anchor of its content element in
`chunkAnchor_stringS`, the heading path in `title`, the chunk text in `content`, the page URL plus anchor, and a
`vectorContent` of the form "page title › heading path: text".

#### Scenario: Content element with a heading

- **WHEN** content element 42 with the heading "Notice period" on the page "Contracts" is chunked
- **THEN** the chunk has `chunkAnchor_stringS` `c42`, a URL ending in `#c42` and a `vectorContent` starting with
  "Contracts › Notice period:"

### Requirement: Chunk sizing

The system SHALL merge content elements shorter than the configured minimum length into the preceding chunk and
split content elements longer than the configured maximum length at headings, then at paragraphs, with the
configured overlap.

#### Scenario: Very short element

- **WHEN** a content element contains only a heading shorter than the minimum length
- **THEN** its text is appended to the preceding chunk and no separate chunk is created

#### Scenario: Very long element

- **WHEN** a content element exceeds the maximum length and contains two subheadings
- **THEN** it is split at the subheadings into chunks that each stay within the maximum length

#### Scenario: Nested content elements

- **WHEN** a container element holds two child content elements with text
- **THEN** one chunk per child is created and each heading path includes the container's heading

### Requirement: Stale chunks are removed

The system SHALL remove the existing chunks of a page document before writing the chunks of a new indexing run of
that page document, and chunks SHALL be removed together with their page by EXT:solr's garbage collection. EXT:solr
writes one page document per language and combination of frontend user groups; the chunks of one page document SHALL
NOT remove the chunks of another.

#### Scenario: Content element deleted

- **WHEN** a content element is deleted and its page is indexed again
- **THEN** the index no longer contains a chunk with that content element's anchor

#### Scenario: Content element restricted to a user group

- **WHEN** a page with a public content element and a content element restricted to a frontend user group is indexed
- **THEN** the chunks of the public page document remain next to the chunks of the page document for that group
- **AND** an anonymous visitor's access filter matches a chunk of the public content element

#### Scenario: Chatbot disabled after indexing

- **WHEN** the chatbot is disabled for a site and one of its pages is indexed again
- **THEN** the index no longer contains chunk documents of that page

#### Scenario: Page deleted

- **WHEN** a page is deleted
- **THEN** the index contains no chunk documents of that page

### Requirement: Only chunks are embedded

The system SHALL write chunk documents through the `textToVector` update chain, while the page document is written
by EXT:solr without it.

#### Scenario: Indexing a page

- **WHEN** a page with the chatbot enabled is indexed
- **THEN** its chunk documents have a vector and the page document has none

### Requirement: Chunks stay out of the site search

The regular site search, its suggestions and its facets SHALL never return chunk documents.

#### Scenario: Search term matching a chunk

- **WHEN** a visitor searches for a term that occurs in a page and in its chunks
- **THEN** the result list contains the page document only

#### Scenario: Suggestions

- **WHEN** a visitor types into the search field
- **THEN** no suggestion is derived from chunk documents

### Requirement: Indexing survives chunking failures

A failure while building chunks SHALL NOT prevent the page document from being indexed.

#### Scenario: Page HTML not captured

- **WHEN** the chatbot is enabled and no rendered HTML was captured for a page document that EXT:solr indexes
- **THEN** the existing chunks of that page document stay unchanged
- **AND** a warning naming the page uid and language is logged

#### Scenario: Page without content elements

- **WHEN** the captured HTML of a page contains no element matching the content element id pattern
- **THEN** the index contains no chunks of that page document

#### Scenario: Unparseable markup

- **WHEN** the captured HTML of a page cannot be parsed
- **THEN** the page document is indexed, no chunks are written for this run and an error is logged with the page uid

#### Scenario: Solr rejects the chunks

- **WHEN** writing the chunks of a page fails
- **THEN** the page document is indexed and an error is logged with the page uid

### Requirement: Pages without chunks are reported

For every site with the chatbot enabled, the reports module SHALL show per Solr core how many indexed page documents
of that site have no chunk, and list up to five of their URLs. The check SHALL use one query per core that returns
only those few page documents.

#### Scenario: Every indexed page has chunks

- **WHEN** every page document of the site in a core has at least one chunk
- **THEN** the status for that core is OK

#### Scenario: Site package without content element ids

- **WHEN** indexed page documents of the site have no chunk, for example because the site package does not render
  ids matching the content element id pattern
- **THEN** the status for that core is a warning with their number and up to five of their URLs

#### Scenario: Chatbot disabled

- **WHEN** the chatbot is disabled for a site
- **THEN** the reports module shows no chunk status for that site
