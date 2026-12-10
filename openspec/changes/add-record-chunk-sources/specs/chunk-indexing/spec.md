# Delta for chunk-indexing

## ADDED Requirements

### Requirement: Chunk sources

The extension SHALL build the chunks of a page document from the page source of the site setting
`solrChatbot.chunking.pageSource`, and the chunks of a record document from the source mapped to its index queue
configuration. By default, pages SHALL use the rendered page HTML and records SHALL get no chunks.

#### Scenario: Default configuration

- **WHEN** a site has no chunk source configured
- **THEN** page chunks are built from the rendered page HTML as before, and no record gets chunks

#### Scenario: Unknown source

- **WHEN** the configured source identifier is not registered
- **THEN** no chunks are written for those documents, the page or record is still indexed and an error naming the
  identifier is logged

### Requirement: Chunks from content element records

With the source `contentElements`, the chunks of a page document SHALL be built from the `tt_content` records the
visitors of that page document variant can see, without depending on the page markup.

#### Scenario: Content element without frame

- **WHEN** a content element is rendered with frame "none", so its markup has no wrapper
- **THEN** it gets a chunk with the anchor `c<uid>`

#### Scenario: Hidden or scheduled content element

- **WHEN** a content element is hidden, or its start time is in the future, or its end time has passed
- **THEN** it gets no chunk

#### Scenario: Content element restricted to a user group

- **WHEN** a content element is restricted to a frontend user group
- **THEN** only the page document variant of that group gets its chunk

#### Scenario: Translation in fallback mode

- **WHEN** a page is indexed in a language with fallback mode and a content element has no translation
- **THEN** the chunk contains the text the frontend shows for that language

#### Scenario: Container element

- **WHEN** a content element is a child of an EXT:container element
- **THEN** its chunk's heading path starts with the header of the container

### Requirement: Chunks of indexed records

With the source `recordFields`, the chunks of a record document SHALL be built from the configured fields of the
record and, if configured, from its related content elements. They SHALL inherit `type`, `uid`, `siteHash`,
language, `access` and `url` of the record document.

#### Scenario: News record

- **WHEN** EXT:solr indexes a news record whose index queue configuration is mapped to `recordFields` with the fields
  `title`, `teaser` and `bodytext`
- **THEN** the news record gets chunks with the URL of its detail page

#### Scenario: Record metadata

- **WHEN** the record mapping names the Solr fields `datetime` and `category_stringM` as metadata
- **THEN** every chunk of the record carries both fields with the values of the record document

#### Scenario: Record deleted

- **WHEN** a record with chunks is deleted or hidden in the backend
- **THEN** EXT:solr's garbage collection removes its chunks together with the record document

### Requirement: Extension point for chunk sources

Third-party extensions SHALL be able to register chunk sources and to change texts and chunk documents through
PSR-14 events.

#### Scenario: Custom source

- **WHEN** an extension registers a source with the identifier `myRecords` and a site maps an index queue
  configuration to it
- **THEN** the documents of that configuration get chunks from that source

#### Scenario: Text changed by an event listener

- **WHEN** a listener of `ModifyContentElementTextEvent` drops the text of an element
- **THEN** that element gets no chunk
