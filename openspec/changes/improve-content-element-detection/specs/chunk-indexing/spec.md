# Spec Delta

## ADDED Requirements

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

## MODIFIED Requirements

### Requirement: Chunk document content

Every chunk document SHALL carry `isChatbotChunk_boolS:true`, the link anchor of its content element in
`chunkAnchor_stringS`, the heading path in `title`, the chunk text in `content`, the page URL plus the link anchor as
fragment (the page URL alone when the anchor is empty), and a `vectorContent` of the form "page title › heading path:
text".

#### Scenario: Content element with a heading

- **WHEN** content element 42 with the heading "Notice period" on the page "Contracts" is chunked
- **THEN** the chunk has `chunkAnchor_stringS` `c42`, a URL ending in `#c42` and a `vectorContent` starting with
  "Contracts › Notice period:"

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
