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
| `solrChatbot.addressForm` | `formal`, `informal` | `formal` | How visitors are addressed where the language distinguishes it ("Sie" or "du"), see [Form of address](#form-of-address) |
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
| `solrChatbot.retrieval.queryFields` | string | `title^2 content` | Fields of the lexical query with their weights (edismax `qf`) |
| `solrChatbot.retrieval.minimumMatch` | string | `2<-1 5<75%` | Words of the question a chunk must contain (edismax `mm`); empty: Solr default |
| `solrChatbot.retrieval.typeBoosts` | stringlist | `[]` | Score factor per record type, entries `type:factor`, for example `tx_news_domain_model_news:1.5` |
| `solrChatbot.retrieval.recencyWeight` | number | `0.3` | How much newer chunks are preferred, 0 to 1; `0` switches the recency boost off |
| `solrChatbot.retrieval.recencyHalfLife` | int | `365` | Age in days at which the recency boost of a chunk is halved |
| `solrChatbot.chat.model` | string | `qwen3:4b-instruct-2507-q4_K_M` | Ollama model that writes the answers; it must honour `think: false` |
| `solrChatbot.chat.systemPrompt` | text | role and tone | Instructions before the fixed grounding rules |
| `solrChatbot.chat.noAnswerText` | string | empty | Answer when no chunk matches or the sources do not answer the question, in every language; empty: built-in label of the language |
| `solrChatbot.chat.noticeText` | string | `LLL:EXT:solr_chatbot/…/chat.xlf:notice` | Notice sent with every answer that cites sources; an `LLL:` reference is translated, empty sends none |
| `solrChatbot.chat.maximumQuestionLength` | int | `500` | Longest question in characters |
| `solrChatbot.chat.maximumHistoryTurns` | int | `6` | Question and answer pairs a client may send along |
| `solrChatbot.chat.timeout` | int | `60` | Seconds one chat model request may take, streamed answer included |
| `solrChatbot.chat.temperature` | string | empty | Ollama option `temperature`, for example `0.2`; empty: default of the model |
| `solrChatbot.chat.contextLength` | int | `0` | Ollama option `num_ctx` in tokens; `0`: default of the model |
| `solrChatbot.chat.timezone` | string | empty | Time zone of today's date in the prompt, for example `Europe/Berlin`; empty: PHP default |
| `solrChatbot.rateLimit.requests` | int | `10` | Questions per client address and site within the interval |
| `solrChatbot.rateLimit.interval` | int | `60` | Sliding window of the rate limit in seconds |
| `solrChatbot.concurrency.maximumAnswers` | int | `4` | Answers of the site written at the same time; further questions get `busy`; `0`: no limit |
| `solrChatbot.concurrency.maximumAnswerTime` | int | `120` | Seconds after which the slot of an answer is free even if its request never ended |
| `solrChatbot.frontend.loadMode` | `widget`, `client`, `none` | `widget` | JavaScript the pages load, see "Frontend" |

```yaml
solrChatbot:
  ollama:
    url: 'http://ollama:11434'
    embeddingModel: 'embeddinggemma'
```

### How chunks are retrieved

For every question two queries run against the chunks of the current site and language that the visitor's frontend
user groups may see: a lexical query over title and content, which finds exact terms such as article numbers, and a
vector query, which finds paraphrases. Each returns up to `vectorTopK` chunks. Reciprocal Rank Fusion scores every
chunk with 1 / (`rankConstant` + rank) per query it appears in; the `resultCount` best chunks above `minimumScore` go
to the chat model. A chunk ranked first by one query scores 1 / 61 ≈ 0.016 with the default rank constant, before
the recency and type factors scale it: with the default recency weight of 0.3, an undated or old chunk ranked first
by one query scores 0.7 / 61 ≈ 0.0115. Check a minimum score against the scores `solr-chatbot:ask -v` shows. When the vector query fails, for example because
Ollama is down, the lexical results are used alone and a warning is logged.

The lexical query searches the question in the `queryFields` with the analyzers of the Solr core, so the stop words
and synonyms maintained for the core in EXT:solr's backend module apply to the chatbot as they do to the site search.
Add filler words of questions such as "gibt" there. Of the remaining words, a chunk must contain the share
`minimumMatch` asks for. The vector query uses the whole question.

Every chunk carries the date of its content: a page its "last updated" date, else its last change of content, a
record the column its mapping names in `dateField`. With a `recencyWeight` w above 0, a chunk's score is multiplied
by (1 − w) + w / (1 + age / `recencyHalfLife`), its age being the distance to today in days in either direction, so
upcoming events count as recent; a chunk without a date gets 1 − w. The `typeBoosts` multiply the score of their
types. Both boosts apply in the lexical query, as edismax `boost` function, and to the fused score. The chat model
sees today's date and the date of every source. Reindex the site after an update so the chunks get their dates.

To see what a question retrieves, run the `ask` command with `-v`: it lists the chunks with their fused, lexical and
vector ranks, score, date, title and URL before the answer.

### Form of address

`solrChatbot.addressForm: informal` makes the chatbot say "du" instead of "Sie" in German. It applies to:

- the answers: the prompt asks the chat model for the informal address wherever the language of the answer
  distinguishes it; English answers do not change,
- the binding notice and the "no answer" text: an `LLL:` reference is looked up with `.informal` appended to its
  key first (`chat.xlf:notice.informal`) and falls back to the reference itself; the shipped "no answer" text does
  not address the visitor and has no informal variant,
- the widget labels that address the visitor (`input`, `error`, `rateLimited`, `busy`), which the site set's
  TypoScript then takes from `widget.xlf:widget.<label>.informal`.

For a notice of your own, give its label an `.informal` variant in every language file that has the label. TYPO3
falls back to the default language for a missing translation, so an `.informal` variant that exists only in the
default file shows its English text on a page in another language. A plain text in `noticeText` or `noAnswerText`
is used as it is, in both forms. If you replace the widget labels by TypoScript, the informal variants are yours to
set as well.

Every site now gets an instruction on the form of address in its prompt, `formal` by default. A site whose own
`systemPrompt` asks for "du" sets `addressForm: informal`, otherwise the formal instruction follows its prompt.

```yaml
solrChatbot:
  addressForm: 'informal'
```

## Solr and Ollama setup

1. **Solr 10.0 with the `language-models` module.** The `solr.xml` shipped with EXT:solr already loads it. With
   your own `solr.xml`, add `language-models` to the modules, for example with the environment variable
   `SOLR_MODULES=language-models`.
2. **An embedding model in Ollama**, for example `ollama pull embeddinggemma`. Its vectors must have as many
   dimensions as the `vector` field of the Solr cores: EXT:solr's configset reads the Java system property
   `solr.vector.dimension`, default 768, which fits `embeddinggemma`. For another model, set the property (EXT:solr's
   Docker image: environment variable `SOLR_VECTOR_DIMENSION`) and recreate the cores.
3. **A chat model in Ollama**, by default `ollama pull qwen3:4b-instruct-2507-q4_K_M`. The extension asks Ollama
   for answers without a thinking phase (`think: false`), so the model must honour it: a thinking model that
   ignores it, such as `qwen3:4b` with Ollama 0.40, writes its reasoning into the answer. Instruct variants without
   a thinking phase are safe choices.
4. **Upload the model** to every core of the site:

   ```bash
   vendor/bin/typo3 solr-chatbot:model:upload <site identifier>
   ```

   Run it again whenever the Ollama URL or the embedding model changes. It replaces the existing model and says
   when a full reindex is needed: vectors created by another model are not comparable.
5. **Check the reports module.** The section "Solr Chatbot" reports for every site with the chatbot set whether
   Solr is 10.0.x, Ollama answers, the chat and the embedding model are installed and the embedding dimension
   matches the `vector` field.
6. **Reindex the site** with EXT:solr's index queue, so the chunks are written with vectors.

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
    dateField = datetime
}
```

- `source`: `recordFields`, or the identifier of a chunk source of another extension (see `Documentation/Developer`).
- `fields`: fields of the record, read in the language of the document; the first one is the chunk title.
- `contentElementRelation`: optional field relating the record to content elements (`content_elements` of EXT:news);
  they are read like content element records and get chunks of their own.
- `metadata`: optional Solr fields of the record document that every chunk copies, such as a date or categories.
- `dateField`: optional column of the record with the date of its content, a Unix timestamp or a `date`/`datetime`
  column: `datetime` for EXT:news, the start date for events. Without it, the chunks of the record have no date.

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

For the frontend, the site set adds the JavaScript module and the `<solr-chatbot>` element to the `PAGE` object named
`page` (`page.includeJSFooter.solrChatbotWidget`, `page.footerData.1796970000`, or
`page.includeJSFooter.solrChatbotClient` in client mode). Sites whose page object has another name copy these lines.

## HTTP API contract

The contract is public API; changing it is a breaking change. The manual page "Chat endpoint" has the same with
examples.

**Request.** `POST <language base>/_chatbot/ask`, for example `/de/_chatbot/ask`, with the JSON body
`{"question": string, "history": [{"role": "user"|"assistant", "content": string}, …]}`. `history` is optional and
holds earlier questions and answers, oldest first; the server keeps no conversation state. Site and language come
from the URL, the visitor's frontend user groups from the session cookie.

**Answer.** Status 200, `Content-Type: application/x-ndjson`, one JSON object per line, sent while the answer is
found and written:

| `type` | Fields | Meaning |
| :--- | :--- | :--- |
| `status` | `code`: `searching` or `writing` | Before the first token: the site's content is searched, then the chat model is asked |
| `token` | `text` | A piece of the answer, plain text; `[n]` cites source `n` |
| `sources` | `sources`: list of `id`, `title`, `url` | The sources the answer cites, with anchored URLs; `id` is the `n` of `[n]` |
| `notice` | `text` | After `sources` of an answer that cites sources: the linked pages are binding (`noticeText`) |
| `error` | `code`: `retrieval_failed` or `chat_model_failed` | The answer broke off |
| `done` | | Last line, exactly once |

`sources` lists only what the answer cites, in ascending order and with the numbers of the citations, so `[2]` in
the text is the source with the `id` 2 even when source 1 is not listed. Without matching content the answer is
`noAnswerText`; the model is told to reply with the same text when the sources do not answer the question. Both,
and every answer without citations, get an empty source list and no notice. A follow-up with
history is first turned into a standalone question by the chat model, which only changes what is searched. Clients
must ignore objects of types they do not know; new types may be added.

`status` exists so a user interface can show honest progress during the seconds before the first token: `searching`
comes first, `writing` when the chat model is asked. Without matching content there is no `writing`, because the
model is not asked. Show the latest status until the first `token`, and ignore codes you do not know; new codes may
be added.

**Rejections** come before any answer, as JSON `{"error": "<code>"}`:

| Status | `error` | Reason |
| :--- | :--- | :--- |
| 400 | `invalid_request` | No JSON object, empty or too long question, invalid or too long history |
| 404 | `not_found` | Chatbot disabled for the site |
| 405 | `method_not_allowed` | Not `POST` |
| 429 | `rate_limited` | Rate limit exceeded; `Retry-After` gives the seconds to wait |
| 503 | `not_indexed` | The language has no Solr core |
| 503 | `busy` | Every answer slot of the site is taken; `Retry-After` (10 seconds) gives the time to wait |

**Proxies.** Every line is flushed as it is written, and `X-Accel-Buffering: no` tells nginx not to buffer. Apache
in front of PHP-FPM needs a FastCGI worker with `flushpackets=on` (`<Proxy "fcgi://php-fpm:9000" flushpackets=on>`,
same URL as the `SetHandler`); output compression and CDN buffering must be off
for `/_chatbot/ask`, or the answer arrives in one piece at the end.

**Good to know**

- Answers come from a language model and can be incomplete or wrong; the linked sources are what counts. The model
  is told to copy dates, deadlines, fees and figures verbatim and to cite them, and every answer with sources ends
  with the notice that the linked pages are binding.
- Questions and answers are not stored or logged by the extension. Logs of web server, proxies and Ollama are the
  operator's.
- When Ollama is down, the stream ends with `error`; the site search is not affected.
- Every question keeps a PHP worker busy until its answer is complete; see [Peak load](#peak-load).

### Peak load

At peak times, such as the start of a semester, many visitors ask at the same time. The rate limit only restrains
single clients; the number of answers written at once is limited by `solrChatbot.concurrency.maximumAnswers` per
site. Questions above it are rejected at once with `503 busy`, so they hold neither a PHP worker nor Ollama.

- **Ollama.** It writes as many answers of a model at once as `OLLAMA_NUM_PARALLEL` allows; further requests wait in
  its queue (`OLLAMA_MAX_QUEUE`) and run into `solrChatbot.chat.timeout`. Set `maximumAnswers` to at most the
  parallel requests of the chat model, summed over all sites sharing the Ollama server. Every parallel request needs
  its own context memory on the GPU.
- **Indexing.** Embeddings for indexing and for every question run on the same Ollama server as the answers
  (`solrChatbot.ollama.url`). Schedule full reindexing outside peak times.
- **PHP workers.** Plan at least `maximumAnswers` workers per site on top of the ones the pages need.
- **Answer time.** Keep `maximumAnswerTime` above `solrChatbot.chat.timeout`. It only matters when a PHP process dies
  during an answer; its slot is free again after that time.
- **Several web servers.** The slots are shared through the database, but the lock that protects them is local to a
  web server, so with several servers the limit can be exceeded for a moment.

## Frontend

`solrChatbot.frontend.loadMode` decides what the pages of a site load:

| Value | The pages load |
| :--- | :--- |
| `widget` | The chat widget `<solr-chatbot>`, a button in the lower right corner that opens the chat |
| `client` | Only the client module `ChatbotClient.js`, for a chat interface of your own |
| `none` | No JavaScript of the chatbot |

Nothing is loaded while `solrChatbot.enabled` is off. All modules are plain ES modules without dependencies, loaded
with `type="module"`.

### The widget

The widget renders answers and source titles as text and links only `http` and `https` URLs. It is operated by keyboard:
Enter sends, Shift+Enter starts a new line, Escape closes and returns focus to the button that opened it. Until the
first piece of the answer arrives, the answer shows what the site is doing, "Searching the website …", then "Writing the
answer …", next to a spinner that turns until then, or stands still with reduced motion. A screen reader hears each of
these steps once and the complete answer when it is finished, not every piece. The message list scrolls, never the page:
a new question moves to the top of the list, and a long answer fills the list below it without pushing the question out
of view; after a reload the list opens at the last question. After an error the question stays in the input. "New
conversation" forgets the conversation, which is kept in the `sessionStorage` of the browser tab otherwise. The sources
are a list numbered with their ids, so "2." in the list is `[2]` in the answer. While the chat window is open, the
button that opens it is hidden. The notice that the linked pages are binding is shown below the sources of every answer
that has them, and announced with the answer. When the site is busy, the widget asks to try again shortly.

**Accessibility.** The widget targets WCAG 2.2 level AA, which covers BITV 2.0 and EN 301 549. The acceptance suite
checks it with an axe-core scan for all WCAG 2.0 to 2.2 A and AA rules, and with tests for keyboard use, focus return, a
single announcement per answer and per progress step, reflow at 400 % zoom, focus not hidden behind the panel, target
sizes of at least 24 by 24 CSS pixels, no dragging, reduced motion, the question kept after an error, and labels in the
language of the page. This holds for the default colours and texts; for your accessibility statement, what you change is
yours to check.

Its texts come from `EXT:solr_chatbot/Resources/Private/Language/widget.xlf` (English, German) in the language of
the page and the [form of address](#form-of-address) of the site; override them like any XLIFF label. The
element's attributes, filled by the site set's TypoScript, are `endpoint`, `history-turns`, `maximum-length` and one
`label-*` per text.

**Theming.** Set custom properties on the element, for example in the site's CSS:

```css
solr-chatbot {
  --solr-chatbot-accent: #8a1538;
  --solr-chatbot-font: "Source Sans 3", sans-serif;
}
solr-chatbot::part(panel) {
  width: 32rem;
}
```

| Custom property | Default | Used for |
| :--- | :--- | :--- |
| `--solr-chatbot-accent` | `#0b5cad` | Buttons, links, focus outline |
| `--solr-chatbot-accent-text` | `#ffffff` | Text on accent-coloured buttons |
| `--solr-chatbot-background` | `#ffffff` | Panel, input and secondary buttons |
| `--solr-chatbot-text` | `#1a1a1a` | Text |
| `--solr-chatbot-muted` | `#4a4a4a` | The sources of an answer |
| `--solr-chatbot-border` | `#6b6b6b` | Borders of panel and input |
| `--solr-chatbot-error` | `#a4161a` | Error messages |
| `--solr-chatbot-focus` | accent | Focus outline |
| `--solr-chatbot-font` | `inherit` | Font family |
| `--solr-chatbot-spacing` | `1rem` | Distance to the window edge and inner spacing |
| `--solr-chatbot-radius` | `0.5rem` | Corner radius |
| `--solr-chatbot-z-index` | `1000` | Stacking order |
| `--solr-chatbot-spinner-size` | `1em` | Size of the spinner next to the progress step |
| `--solr-chatbot-spinner-color` | accent | Colour of the spinner |

Parts: `launcher`, `panel`, `header`, `title`, `clear`, `close`, `messages`, `message`, `question`, `answer`,
`status`, `spinner`, `status-text`, `sources`, `source`, `notice`, `form`, `input`, `send`, `stop`.

The spinner is a CSS ring, hidden from assistive technology; the step text and `aria-busy` carry the meaning. Replace
it through `solr-chatbot::part(spinner)`, or hide it with `display: none` there.

You are responsible for the contrast of the colours you set: text and controls need a contrast ratio of at least
4.5:1 and 3:1, against the panel and against the page behind the launcher. Keep a visible focus outline, keep the
parts at least 24 by 24 CSS pixels, and do not add animations that ignore `prefers-reduced-motion`.

### Building a custom UI

Set `loadMode` to `client` and build on `ChatbotClient`, or use the HTTP API above directly. The client posts the
question with the recent history, reads the stream and emits an event per object:

```html
<form id="chat"><input name="question"><button>Ask</button></form>
<p id="status" aria-live="polite"></p>
<p id="answer"></p>
<ol id="sources"></ol>
<p id="notice"></p>
<script type="module">
  // In Composer mode the path is /_assets/<hash>/JavaScript/ChatbotClient.js; read it from the script tag
  // the site set adds.
  const url = document.querySelector('script[src*="/JavaScript/ChatbotClient.js"]').src;
  const { ChatbotClient } = await import(url);
  const client = new ChatbotClient({ endpoint: '/_chatbot/ask', maximumHistoryTurns: 6 });
  const answer = document.getElementById('answer');
  const sources = document.getElementById('sources');
  const notice = document.getElementById('notice');

  const status = document.getElementById('status');
  const progress = { searching: 'Searching the website …', writing: 'Writing the answer …' };
  client.addEventListener('status', (event) => status.textContent = progress[event.detail.code] ?? status.textContent);
  client.addEventListener('token', (event) => {
    status.textContent = '';
    answer.append(event.detail.text);
  });
  client.addEventListener('sources', (event) => {
    for (const source of event.detail.sources) {
      const item = document.createElement('li');
      item.value = Number(source.id);
      const link = document.createElement('a');
      link.href = source.url;
      link.textContent = source.title;
      item.append(link);
      sources.append(item);
    }
  });
  client.addEventListener('notice', (event) => notice.textContent = event.detail.text);
  client.addEventListener('error', (event) => {
    status.textContent = '';
    answer.textContent = event.detail.code === 'rate_limited' || event.detail.code === 'busy'
      ? `Please try again in ${event.detail.retryAfter} seconds.`
      : 'The question could not be answered.';
  });
  document.getElementById('chat').addEventListener('submit', (event) => {
    event.preventDefault();
    answer.textContent = '';
    notice.textContent = '';
    sources.replaceChildren();
    client.ask(event.target.question.value);
  });
</script>
```

| Member | Meaning |
| :--- | :--- |
| `new ChatbotClient({endpoint, maximumHistoryTurns, storage, storageKey})` | `endpoint` is `<language base>_chatbot/ask`; `maximumHistoryTurns` (default 6) must not exceed `solrChatbot.chat.maximumHistoryTurns`; `storage` defaults to `sessionStorage`, `null` keeps nothing |
| `ask(question)` | Sends the question; resolves when the answer is complete, failed or cancelled. A running question is cancelled first |
| `cancel()` | Aborts the running question; its partial answer is not kept |
| `clear()` | Forgets the conversation |
| `conversation` | The questions and answers so far, `{role, content, sources, notice?}`, oldest first |
| `busy` | Whether a question is running |

| Event | `detail` |
| :--- | :--- |
| `status` | `{code}`, before the first token: `searching`, then `writing`; ignore unknown codes |
| `token` | `{text}`, a piece of the answer |
| `sources` | `{sources: [{id, title, url}]}`, the cited sources; `id` is the `n` of `[n]`, empty when nothing is cited |
| `notice` | `{text}`, the notice that the linked pages are binding; show it with the answer |
| `done` | `{answer, sources, notice?}`, the complete answer; it is now part of the history |
| `error` | `{code, status, retryAfter}`: a code of the endpoint, `network_error` or `invalid_response` |

Every question ends with exactly one `done` or `error`, or with none when cancelled. Objects of unknown types in the
stream are skipped, so a client keeps working when the endpoint gains new events. Render all texts as text
(`textContent`), never as HTML.

## Console commands

| Command | Purpose | Delivered by |
| :--- | :--- | :--- |
| `solr-chatbot:model:upload <site>` | Upload the embedding model to the Solr cores of a site | `add-embedding-model-setup` |
| `solr-chatbot:ask <site> <language id> <question>` | Answer a question as an anonymous visitor, with sources; with `-v` the retrieved chunks first | `add-chat-endpoint`, `tune-retrieval` |
