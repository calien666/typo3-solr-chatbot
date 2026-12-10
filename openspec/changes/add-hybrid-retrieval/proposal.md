# Proposal

## Why

The chatbot can only answer as well as the chunks it is given. Vector search finds paraphrases but misses exact
terms such as product names, article numbers or legal references; lexical search does the opposite. Solr 10.0 has
no native rank fusion, so both result lists have to be fused in PHP. Every query must also enforce site, language
and access isolation, because retrieved text is shown to the visitor.

## What Changes

- A retrieval service that runs a lexical (edismax) and a vector (`knn_text_to_vector`) query against the chunks of
  the current site and language, filtered by the visitor's access groups.
- Reciprocal Rank Fusion of both result lists in PHP, with a configurable result count and minimum score.
- Degradation to lexical results when the vector query fails.

## Capabilities

### New Capabilities

- `retrieval`: finding the chunks that best match a question for a given site, language and visitor.

### Modified Capabilities

None.

## Impact

- Relies on change `add-chunk-indexing` (chunk fields) and `add-embedding-model-setup` (model `language-models`).
- Uses EXT:solr's connection manager and the configset's `typo3access` and `knn_text_to_vector` query parsers.
- Out of scope: Solr-side rank fusion (not available in Solr 10.0), re-ranking with a language model, retrieval of
  non-chunk documents.
