# Proposal

## Why

Visitors need a chat interface, but sites differ in their frontend stack. Tying the frontend to a UI library
(Lit, React, Vue) would force that library onto every site and exclude integrators who use another one. The
extension therefore ships a dependency-free client module for the HTTP contract and, on top of it, an optional
default widget that any site can replace.

## What Changes

- `ChatbotClient`: a dependency-free ES module that sends questions to the `chat-api` endpoint, parses the NDJSON
  stream, keeps the conversation history and emits events.
- `<solr-chatbot>`: a native custom element without dependencies, built on the client, as the default UI.
- A site setting choosing what is loaded on the page: widget, client only, or nothing.

## Capabilities

### New Capabilities

- `frontend-client`: the JavaScript module that talks to the chat endpoint, usable without the default UI.
- `frontend-widget`: the default, accessible chat UI shipped with the extension.

### Modified Capabilities

None.

## Impact

- Relies on change `add-chat-endpoint` (HTTP contract).
- TypeScript compiled 1:1 with `tsc`, no bundler, built files committed (AGENTS.md section 7).
- Out of scope: framework-specific wrappers (React, Vue components), server-side rendering of the widget,
  persistent conversations beyond the browser session.
