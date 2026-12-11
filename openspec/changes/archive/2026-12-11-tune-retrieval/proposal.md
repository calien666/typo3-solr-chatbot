# Proposal

## Why

On a real installation with about 8500 chunks, the question "Was gibt es Neues auf der Website?" was answered from
old news such as "Durchstarten in 2020". The lexical query matched 95 chunks only through filler words like "gibt",
"es" and "neues", nothing in the retrieval knows how old a chunk is, and the model sees neither the date of a source
nor today's date. The `changed` field of the chunks cannot help: on that installation it holds the time of a database
import. The model then either refused or picked an arbitrary chunk.

Integrators need to tune retrieval and answering per site instead of living with fixed query fields and weights.

## What Changes

- Every chunk document carries the date of its content in `chunkDate_dateS`: for a page its "last updated" date,
  else its last change of content (`SYS_LASTCHANGED`); for a record the column its mapping names in `dateField`
  (`datetime` for news, the start of an event). Without a date the field is left out.
- Retrieval reads the date and the record type of every chunk. The prompt shows the date with each numbered source
  and states today's date in the time zone of the site.
- An optional recency boost ranks newer chunks higher, in the lexical query (an edismax `boost` function) and in the
  fusion. Its weight and half-life are site settings; weight 0 switches it off.
- The query fields with their weights, the edismax minimum match and per-type boosts become site settings. The
  default minimum match requires most words of the question to match, after the analyzers of the core removed their
  stop words. Stop words stay the managed lists of the Solr cores, which integrators maintain in EXT:solr's backend
  module for the site search and the chatbot alike; the documentation says so.
- `solr-chatbot:ask -v` prints the retrieved chunks before the answer: fused rank, lexical rank, vector rank, title,
  URL, date and score.
- Ollama `options` (`temperature`, `num_ctx`) can be set per site; empty keeps the defaults of the model.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `chunk-indexing`: chunk documents carry their content date; record mappings name a date field.
- `retrieval`: configurable lexical query, type and recency boosts, ranks per query in the result.
- `chat-api`: dates in the prompt, model options and the diagnostics of the command.

## Impact

- `ChunkDocumentFactory`, `ChunkIndexer`, a new `ChunkDateResolver`, `RecordChunkMapping` and its factory.
- `RetrievalService`, `ReciprocalRankFusion`, new `LexicalQueryBuilder` and `RelevanceBoost`,
  `RetrievalConfiguration` and its factory, `RetrievedChunk`, `ScoredChunk`.
- `PromptBuilder`, `ChatService`, `ChatConfiguration` and its factory, `OllamaChatClient`, `AskCommand`.
- New site settings under `solrChatbot.retrieval.*` and `solrChatbot.chat.*`. Chunks get their date only when their
  page or record is indexed again, so sites have to reindex for the recency boost and the dates in the prompt.
- The lexical query changes with the new defaults: fewer, better matching chunks for questions full of filler words.
