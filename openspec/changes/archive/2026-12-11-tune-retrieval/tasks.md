# Tasks

## 1. Content date

- [x] 1.1 Unit tests, then a `dateField` in the record mapping
- [x] 1.2 Unit tests, then `ChunkDocumentFactory` writing `chunkDate_dateS`
- [x] 1.3 Functional tests, then a `ChunkDateResolver` reading the date of pages and records, used by `ChunkIndexer`

## 2. Retrieval

- [x] 2.1 Unit tests, then the new retrieval settings with their validation
- [x] 2.2 Unit tests, then `RelevanceBoost` and `LexicalQueryBuilder` with query fields, minimum match and the
      boost function
- [x] 2.3 Unit tests, then the fusion applying the boost factor and keeping the ranks per list
- [x] 2.4 Functional tests, then `RetrievalService` sending the new lexical query and reading type and date

## 3. Answering

- [x] 3.1 Unit tests, then today's date and the source dates in the prompt
- [x] 3.2 Functional tests, then `ChatService` passing the date in the time zone of the site
- [x] 3.3 Functional tests, then Ollama `options` from the site settings
- [x] 3.4 Functional tests, then `solr-chatbot:ask -v` printing the retrieved chunks

## 4. Documentation

- [x] 4.1 Settings definitions and labels, `INTEGRATOR.md` and `Documentation/` for every new setting and `dateField`
