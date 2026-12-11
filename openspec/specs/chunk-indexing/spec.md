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

Every chunk document SHALL carry `isChatbotChunk_boolS:true`, the link anchor of its content element in
`chunkAnchor_stringS`, the heading path in `title`, the chunk text in `content`, the page URL plus the link anchor as
fragment (the page URL alone when the anchor is empty), and a `vectorContent` of the form "page title › heading path:
text".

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

- **WHEN** no content element is detected in the captured HTML of a page and the heading fallback is disabled
- **THEN** the index contains no chunks of that page document

#### Scenario: Unparseable markup

- **WHEN** the captured HTML of a page cannot be parsed
- **THEN** the page document is indexed, no chunks are written for this run and an error is logged with the page uid

#### Scenario: Solr rejects the chunks

- **WHEN** writing the chunks of a page fails
- **THEN** the page document is indexed and an error is logged with the page uid

### Requirement: Pages without chunks are reported

For every site with the chatbot enabled, the reports module SHALL show per Solr core how many indexed page documents
of that site have no chunk, and list up to five of their URLs. The check SHALL use bounded queries that return the
number of page documents and only those few page documents without chunks. It SHALL warn only when at most 10 % of
the page documents of the site in that core have chunks, and otherwise inform.

#### Scenario: Every indexed page has chunks

- **WHEN** every page document of the site in a core has at least one chunk
- **THEN** the status for that core is OK

#### Scenario: Some pages without text

- **WHEN** 3 of 40 page documents of the site in a core have no chunk, for example pages with only a plugin
- **THEN** the status for that core is informational with the number 3 and their URLs

#### Scenario: Site package without content element ids

- **WHEN** 38 of 40 page documents of the site in a core have no chunk
- **THEN** the status for that core is a warning with their number and up to five of their URLs

#### Scenario: Chatbot disabled

- **WHEN** the chatbot is disabled for a site
- **THEN** the reports module shows no chunk status for that site

### Requirement: Content elements are matched by a configured attribute

The system SHALL treat an element in the searchable part of the page HTML as matching when the value of the configured
attribute (`id`, `class` or a `data-*` attribute) matches the configured pattern; for `class`, each class name is
matched on its own. The default is the attribute `id` with the pattern `/^c[0-9]+$/`.

#### Scenario: Site package marking elements with a data attribute

- **WHEN** the attribute is `data-ce` with the pattern `/^[0-9]+$/` and the page renders `<section data-ce="7">`
- **THEN** that `section` is detected as a content element

#### Scenario: Class names

- **WHEN** the attribute is `class` with the pattern `/^ce-[0-9]+$/` and an element has `class="ce ce-12"`
- **THEN** that element is detected as a content element

### Requirement: Content elements are detected by wrapper or anchor

A matching element with content SHALL be a wrapper whose content is its own. A matching element without text and
without child elements SHALL be an anchor whose content runs over its following siblings up to the next sibling that
matches or contains a match, or the end of its parent. The detection mode `auto` (default) uses both, `wrapper` only
wrappers, and `anchor` treats every matching element as an anchor.

#### Scenario: Element with a frame

- **WHEN** fluid_styled_content renders content element 12 with the frame "default" as `<div id="c12">` around its
  header and text
- **THEN** one content element with the text of that `div` is detected

#### Scenario: Element with the frame "none"

- **WHEN** fluid_styled_content renders content element 12 with the frame "none" as `<a id="c12"></a>` followed by its
  header and text, and content element 13 follows the same way
- **THEN** two content elements are detected, the first with the header and text between the two anchors

#### Scenario: Translated element with a frame

- **WHEN** the German translation 34 of content element 12 is rendered as `<div id="c12">` that starts with
  `<a id="c34"></a>`
- **THEN** one content element with the text of the `div` is detected and it is no container

#### Scenario: Translated element with the frame "none"

- **WHEN** the German translation 34 of content element 12 is rendered as `<a id="c12"></a><a id="c34"></a>` followed
  by its header and text
- **THEN** one content element with that header and text is detected

#### Scenario: Wrapper detection only

- **WHEN** the detection mode is `wrapper` and the page contains `<a id="c12"></a>` followed by text
- **THEN** no content element is detected for it

### Requirement: Link anchor of a chunk

The link anchor of a content element SHALL be the `id` of its wrapper, else the `id` of its start anchor, else the
`id` of the nearest element before it whose `id` matches the configured pattern. Only an `id` that matches the
pattern SHALL become a link anchor. Without such an `id` the anchor is empty.

#### Scenario: Arbitrary id before the element

- **WHEN** the attribute is `data-ce` with the pattern `/^c[0-9]+$/`, `<section data-ce="c7">` has no `id` and the
  nearest `id` before it is a form field's `<input id="email">`
- **THEN** its chunks have an empty `chunkAnchor_stringS` and the page URL without fragment

#### Scenario: Matching id before the element

- **WHEN** the attribute is `data-ce` with the pattern `/^c[0-9]+$/`, `<section data-ce="c7">` has no `id`, and
  `<a id="c6"></a>` is the nearest element before it with a matching `id`
- **THEN** its chunks link to the page URL with the fragment `#c6`

#### Scenario: No id anywhere

- **WHEN** a content element and everything before it in the searchable part carry no `id`
- **THEN** its chunks have an empty `chunkAnchor_stringS` and the page URL without fragment

### Requirement: Heading fallback

With the heading fallback enabled, the system SHALL split the searchable part of a page in which no content element
is detected at its headings `h1` to `h6`, one section per heading. It is disabled by default.

#### Scenario: Page without detectable elements

- **WHEN** the heading fallback is enabled and a page without matching elements contains two `h2` with text after each
- **THEN** two sections are chunked, each starting with its heading

#### Scenario: Fallback disabled

- **WHEN** the heading fallback is disabled and a page contains no matching element
- **THEN** the page produces no chunks

### Requirement: Chunk status links to the overview

Every informational or warning status about pages without chunks SHALL link to the "Chatbot chunks" backend module
for the root page of the site.

#### Scenario: Link to the overview

- **WHEN** the chunk status for a core is informational or a warning
- **THEN** it links to the "Chatbot chunks" module for the root page of the site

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
