# Proposal

## Why

Visitors need a chat interface, but sites differ in their frontend stack. Tying the frontend to a UI library
(Lit, React, Vue) would force that library onto every site and exclude integrators who use another one. The
extension therefore ships a dependency-free client module for the HTTP contract and, on top of it, an optional
default widget that any site can replace.

Public bodies in Germany must meet BITV 2.0, which refers to EN 301 549 and thereby WCAG 2.1 level AA. A widget that
fails it blocks the extension from their sites, so the widget targets WCAG 2.2 level AA, which also covers the
criteria expected in coming revisions of EN 301 549.

## What Changes

- `ChatbotClient`: a dependency-free ES module that sends questions to the `chat-api` endpoint, parses the NDJSON
  stream, keeps the conversation history and emits events.
- `<solr-chatbot>`: a native custom element without dependencies, built on the client, as the default UI,
  conforming to WCAG 2.2 level AA and checked with axe-core in the acceptance suite.
- The binding notice of the endpoint below the sources, and a message of its own when the endpoint is busy.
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
- `@axe-core/playwright` is a development dependency of the acceptance suite only; nothing is added to the shipped
  assets.
- Out of scope: framework-specific wrappers (React, Vue components), server-side rendering of the widget,
  persistent conversations beyond the browser session.
