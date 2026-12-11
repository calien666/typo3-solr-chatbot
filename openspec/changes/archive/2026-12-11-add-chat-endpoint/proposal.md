# Proposal

## Why

Visitors need one HTTP endpoint that takes a question, finds the matching chunks and returns an answer written by
an Ollama chat model, grounded only in the site's content and with links to its sources. The answer must start to
appear quickly, so it is streamed. The endpoint is public, so it needs input limits, rate limiting and protection
against prompt injection through indexed content.

A wrong deadline or fee in an answer can harm a visitor, and the site owner is accountable for it, so values are
copied from the sources and every answer points to the binding pages. One Ollama server answers only a few requests
at the same time, and at peak times (the start of a semester) many visitors ask at once.

## What Changes

- A PSR-15 middleware answering `POST <site base>/_chatbot/ask` with an NDJSON stream.
- A chat service: resolve follow-up questions, retrieve chunks, build the prompt, stream the Ollama answer, send the
  sources.
- An Ollama chat client (`/api/chat`, streaming) behind an interface.
- Site settings for the chat model, the system prompt, input limits and the rate limit.
- A translatable notice that the linked pages are binding, sent as its own event with every answer based on sources.
- A per-site limit of answers generated at the same time; above it, questions are rejected at once as `busy`.
- A console command `solr-chatbot:ask` using the same service.
- A reports module status check for the chat model.

## Capabilities

### New Capabilities

- `chat-api`: the public HTTP contract for asking questions and receiving streamed, source-backed answers.

### Modified Capabilities

None.

## Impact

- Relies on change `add-hybrid-retrieval`.
- The HTTP contract is public API for integrators building their own UI; it is documented in `INTEGRATOR.md` and
  changes to it are breaking changes (`[!!!]`).
- Uses `symfony/rate-limiter` and Guzzle as shipped with TYPO3 core; no new dependency.
- Out of scope: storing conversations or questions, analytics, chat providers other than Ollama, authentication
  beyond TYPO3's frontend user session.
