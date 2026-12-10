# Integrator guide

How to configure Solr Chatbot, wire it into a site and build your own user interface. For installation see the
[README](README.md).

The extension is under development. Sections without content say which OpenSpec change delivers them.

## Configuration

Settings are site settings, delivered by the site set `calien/solr-chatbot`. Set them in the site settings module or
in the site's `settings.yaml`.

| Setting | Type | Default | Effect |
| :--- | :--- | :--- | :--- |
| `solrChatbot.ollama.url` | URL | `http://localhost:11434` | Base URL of Ollama, without `/v1`, as **Solr** reaches it |
| `solrChatbot.ollama.embeddingModel` | string | `embeddinggemma` | Ollama model that turns chunks and questions into vectors |
| `solrChatbot.enabled` | bool | `true` | Write chunks for the pages of this site; when off, the next indexing run removes them |
| `solrChatbot.chunking.pageSource` | string | `renderedHtml` | Source of page chunks: `renderedHtml` or `contentElements`, see [Sources of page chunks](#sources-of-page-chunks) |
| `solrChatbot.chunking.colPos` | stringlist | `[]` | Columns the `contentElements` source reads; empty reads all |
| `solrChatbot.chunking.typeFields` | stringlist | `[]` | Further fields per CType for `contentElements`, entries `CType:field,field` |
| `solrChatbot.chunking.detection` | string | `auto` | `wrapper`, `anchor` or both (`auto`), see [Indexing](#indexing) |
| `solrChatbot.chunking.elementAttribute` | string | `id` | Attribute that marks a content element: `id`, `class` or a `data-*` attribute |
| `solrChatbot.chunking.elementPattern` | string | `/^c[0-9]+$/` | Regular expression for the value of that attribute |
| `solrChatbot.chunking.headingFallback` | bool | `false` | Split pages without detected content elements at their headings |
| `solrChatbot.chunking.minimumLength` | int | `200` | Shorter content elements join the preceding chunk |
| `solrChatbot.chunking.maximumLength` | int | `1500` | Longer content elements are split; at least `minimumLength + 1` |
| `solrChatbot.chunking.overlap` | int | `150` | Characters repeated at the start of the next part; less than half the maximum |
| `solrChatbot.retrieval.resultCount` | int | `5` | Chunks given to the chat model for one question |
| `solrChatbot.retrieval.vectorTopK` | int | `20` | Candidates of the lexical and of the vector query; at least `resultCount` |
| `solrChatbot.retrieval.rankConstant` | int | `60` | k of Reciprocal Rank Fusion, at least 1 |
| `solrChatbot.retrieval.minimumScore` | number | `0` | Chunks with a lower fused score are dropped; `0` keeps all |

```yaml
solrChatbot:
  ollama:
    url: 'http://ollama:11434'
    embeddingModel: 'embeddinggemma'
```

Further settings arrive with later changes: chat model, system prompt, input limits and rate limit
(`add-chat-endpoint`); what the frontend loads (`add-frontend-client`).

### How chunks are retrieved

For every question two queries run against the chunks of the current site and language that the visitor's frontend
user groups may see: a lexical query over title and content, which finds exact terms such as article numbers, and a
vector query, which finds paraphrases. Each returns up to `vectorTopK` chunks. Reciprocal Rank Fusion scores every
chunk with 1 / (`rankConstant` + rank) per query it appears in; the `resultCount` best chunks above `minimumScore` go
to the chat model. A chunk ranked first by one query scores 1 / 61 ≈ 0.016 with the default rank constant, so a
minimum score above that requires both queries to find a chunk. When the vector query fails, for example because
Ollama is down, the lexical results are used alone and a warning is logged.

## Solr and Ollama setup

1. **Solr 10.0 with the `language-models` module.** The `solr.xml` shipped with EXT:solr already loads it. With
   your own `solr.xml`, add `language-models` to the modules, for example with the environment variable
   `SOLR_MODULES=language-models`.
2. **An embedding model in Ollama**, for example `ollama pull embeddinggemma`. Its vectors must have as many
   dimensions as the `vector` field of the Solr cores: EXT:solr's configset reads the Java system property
   `solr.vector.dimension`, default 768, which fits `embeddinggemma`. For another model, set the property (EXT:solr's
   Docker image: environment variable `SOLR_VECTOR_DIMENSION`) and recreate the cores.
3. **Upload the model** to every core of the site:

   ```bash
   vendor/bin/typo3 solr-chatbot:model:upload <site identifier>
   ```

   Run it again whenever the Ollama URL or the embedding model changes. It replaces the existing model and says
   when a full reindex is needed: vectors created by another model are not comparable.
4. **Check the reports module.** The section "Solr Chatbot" reports for every site with the chatbot set whether
   Solr is 10.0.x, Ollama answers, the embedding model is installed and its dimension matches the `vector` field.
5. **Reindex the site** with EXT:solr's index queue, so the chunks are written with vectors.

The site search keeps its query type: the extension never sets `plugin.tx_solr.search.query.type`. Only the
chatbot's chunks are embedded, pages are not.

**Good to know**

- The operator chooses the embedding model and where Ollama runs; the extension only sends text to the configured
  URL, through Solr.
- Ollama runs without a GPU. On a CPU-only machine, `embeddinggemma` needs about 0.1 seconds per chunk: 1,000 pages
  with 10 chunks each take about 18 minutes of embedding per full reindex. Each chunk adds about 3 KB of vector; plan
  free memory of about the size of all vectors. See [DEVELOPER.md](DEVELOPER.md#cost-of-the-vectors).
- When Ollama is down while a page is indexed, the page loses its chunks until it is indexed again, and the TYPO3 log
  names the page. EXT:solr still indexes the page itself, so the site search keeps working.
- Switching the embedding model means uploading it again and a full reindex; another dimension also needs new cores.

## Indexing

The chatbot answers from **chunks**: pieces of a page or record, one or more per content element. They are written
while EXT:solr indexes the page or record, so the regular index queue keeps them up to date; there is no separate
queue. The list below describes pages with the default source, the rendered page HTML; see
[Sources of page chunks](#sources-of-page-chunks) for the alternative and [Records](#records) for records.

- **What becomes a chunk.** The page HTML is read as a visitor sees it, between EXT:solr's search markers
  (`<!--TYPO3SEARCH_begin-->` / `<!--TYPO3SEARCH_end-->`), or the whole page without markers. An element whose
  `elementAttribute` matches `elementPattern` marks a content element (for `class`, each class name is matched on
  its own). Scripts, styles, `noscript`, templates and SVG are ignored.
- **Wrappers and anchors.** A matching element with content is a **wrapper**: the content element is what it
  contains. An empty matching element is an **anchor**: the content element runs over its following siblings up to
  the next content element on the same level. fluid_styled_content needs both: `<div id="c123">` around elements
  with a frame, `<a id="c123"></a>` before elements with the frame "none". The default `detection: auto` handles
  both; `wrapper` ignores empty matching elements, `anchor` reads the siblings after every matching element. The
  extra `<a id="c…"></a>` of a translated element belongs to its element.
- **Headings.** The headings of a content element and of the containers around it form its heading path, which
  becomes the chunk title. A content element whose only text is a heading produces no chunk of its own.
- **Size.** Content elements shorter than `minimumLength` join the preceding chunk while the result stays within
  `maximumLength`. Longer ones are split at their headings first, then between paragraphs or words, and each part
  repeats the last `overlap` characters of the previous one.
- **Links.** Every chunk links to its content element: the page URL with `#<id>`, where the id is the element's own,
  else that of its anchor, else the nearest id before it, each only if it matches `elementPattern`. An id that does
  not match, such as that of a form field, is never used; without a matching id the chunk links to the page.
- **Visibility.** A chunk copies site, language, access and rootline from its page, so a chunk is only found
  where its page is found, and EXT:solr removes it together with the page.

### Good to know

- The chatbot knows what the pages show, nothing else. Editors are responsible for the content, deadlines and figures
  on those pages; a change reaches the chatbot when EXT:solr indexes the page again.
- A chunk is only found where its page is found, so visibility depends on correct access settings (frontend user
  groups) on pages and content elements, which integrators and editors maintain.
- Each language has its own chunks, built from that language version of the page. An untranslated or outdated
  translation gives the chatbot nothing or outdated text in that language.
- A record chunk is visible to the same visitors as the record document in the site search. EXT:solr takes the
  access of a record only from its own frontend user groups (`access` is `r:<fe_group>`); the access of its detail
  page or storage folder does not apply. A news record without user groups is public in the chatbot, even when its
  detail page is restricted: restrict the record itself.
- The related content elements of a record only get chunks when they are visible to every visitor the record admits.
  A record of several user groups, or of "any login" and a group, is shown to a visitor of any one of them.

### Sources of page chunks

`solrChatbot.chunking.pageSource` decides where the text of page chunks comes from:

| | Rendered page HTML (`renderedHtml`, default) | Content element records (`contentElements`) |
| :--- | :--- | :--- |
| Reads | The HTML EXT:solr renders for the page | The `tt_content` records of the page |
| Depends on the markup | Yes, see below | No |
| Plugins, menus, TypoScript content | Included, as far as they render text inside the search markers | Not included |
| Fields read | Everything the templates show | Header, subheader, bodytext, table rows, bullet lists, and `typeFields` |
| Link anchor | The id found in the markup | Always `#c<uid>`, as fluid_styled_content renders it |

The content element records are read the way the frontend shows them to the visitors of each page document variant:
in the language of the document with overlays in connected mode and the default language where the language falls
back to it, without hidden, scheduled or expired elements, and only with the elements the frontend user groups of the
variant may see. `colPos` limits the columns; children of an EXT:container element follow their container, whose
header starts their heading path. `typeFields` adds fields per content element type, for example of a Content Block:

```yaml
solrChatbot:
  chunking:
    pageSource: 'contentElements'
    colPos: ['0']
    typeFields: ['faq:question,answer']
```

Choose the records when the markup cannot be detected reliably or only editorial content should reach the chatbot;
keep the rendered HTML when plugins or TypoScript render text the chatbot should know.

### Records

Records with a detail page (news, events, products) are documents of their own in EXT:solr. They get chunks when
their index queue configuration has a `chatbot` block:

```typoscript
plugin.tx_solr.index.queue.news.chatbot {
    source = recordFields
    fields = title, teaser, bodytext
    contentElementRelation = content_elements
    metadata = datetime, category_stringM
}
```

- `source`: `recordFields`, or the identifier of a chunk source of another extension (see `Documentation/Developer`).
- `fields`: fields of the record, read in the language of the document; the first one is the chunk title.
- `contentElementRelation`: optional field relating the record to content elements (`content_elements` of EXT:news);
  they are read like content element records and get chunks of their own.
- `metadata`: optional Solr fields of the record document that every chunk copies, such as a date or categories.

Without a `chatbot` block a record gets no chunks. Record chunks link to the record document's URL, the detail page;
chunks of related content elements add `#c<uid>`. They copy type, uid, site, language and access of the record
document, so EXT:solr's garbage collection removes them with the record. Only records EXT:solr indexes can get chunks.

### Markup without `id="c<uid>"`

Site packages with other markup set the attribute and pattern of their content elements:

| Markup | `elementAttribute` | `elementPattern` |
| :--- | :--- | :--- |
| `<section id="content-123">` | `id` | `/^content-[0-9]+$/` |
| `<div class="ce ce-123">` | `class` | `/^ce-[0-9]+$/` |
| `<article data-content-element="123">` | `data-content-element` | `/^[0-9]+$/` |

Link anchors only use ids matching the pattern, so with `class` or `data-*` the chunks of an element link to the
page unless an id matching the pattern precedes it.

A page with no detected content element produces no chunks. With `headingFallback: true` it is split at its headings
`h1` to `h6` instead; leave it off while the pattern is being set up, because it would hide a wrong pattern.

### Reports status

The reports module shows, per site and Solr core, under "Solr Chatbot chunks" how many indexed pages have no chunk,
with up to five of their URLs:

- **OK** when every indexed page has chunks,
- **Info** when some pages have none, usually pages with only a plugin, a form or images,
- **Warning** when at most a tenth of the indexed pages have chunks, which means the content elements of the site
  package are not detected: check `elementAttribute` and `elementPattern`, then reindex.

Info and warning link to the chunk overview of the site.

### Chunk overview

The backend module "Apache Solr" → "Chatbot chunks" shows what was indexed for the chatbot. It uses EXT:solr's page
tree and only reads; select a page, and a language in the docheader:

- **Page.** Every page document of the page in the core of the language, one per combination of frontend user groups
  that sees different content, with its `access` value and its chunks: link anchor, heading path, number of
  characters. A page document without chunks names the detection settings; a
  page without page document is not indexed in that language.
- **Site root.** Additionally, per Solr core of the site, the number of page documents, chunks and page documents
  without chunks, and the page documents without chunks of the selected language, 20 per page.

Backend users see the module like EXT:solr's own modules, and only pages they may read.

### Reindexing

Each indexing run of a page replaces all of its chunks. Reindex the site with EXT:solr's index queue (backend
module "Apache Solr" → "Index Queue", or the scheduler task) after:

- installing the extension or adding the site set to a site,
- updating this extension, since a new version may detect content elements differently,
- changing any `solrChatbot.chunking` setting or `solrChatbot.enabled`,
- adding or changing the `chatbot` block of an index queue configuration,
- changing the embedding model (see [Solr and Ollama setup](#solr-and-ollama-setup)).

A failure while chunking a page or record, or a chunk source that is not registered, is written to the TYPO3 log
with the page or record; EXT:solr still indexes the page or record itself.

## TypoScript

The site set adds one query filter to EXT:solr's site search, so chunks never show up in search results,
suggestions or facet counts:

```typoscript
plugin.tx_solr.search.query.filter.solrChatbotExcludeChunks = -isChatbotChunk_boolS:true
```

Keep it when you configure `plugin.tx_solr.search.query.filter` yourself. A `sys_template` record with "Clear
setup" discards the TypoScript of all site sets, this filter included; add the line to that record in that case.

## HTTP API contract

The public chat endpoint is not implemented yet. It is delivered by `add-chat-endpoint`: a `POST` request to
`<site base>/_chatbot/ask` answered with an NDJSON stream. This section will hold the request format, the stream
events and the error cases. The contract is public API for integrators; changes to it are breaking changes.

## Building a custom UI

Integrators can build their own UI on the HTTP API or on the dependency-free JavaScript client module. Neither is
implemented yet. The client and the default widget are delivered by `add-frontend-client`; the HTTP API by
`add-chat-endpoint`.

## Console commands

| Command | Purpose | Delivered by |
| :--- | :--- | :--- |
| `solr-chatbot:model:upload <site>` | Upload the embedding model to the Solr cores of a site | `add-embedding-model-setup` |
| `solr-chatbot:ask` | Not implemented yet | `add-chat-endpoint` |
