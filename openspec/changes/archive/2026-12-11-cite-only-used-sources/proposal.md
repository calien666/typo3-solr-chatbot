# Proposal

## Why

Testing the chatbot with a real site and a small chat model showed two misleading answers. A question the site cannot
answer produced a refusal that cited all five retrieved chunks, listed them as sources and added the notice that the
linked pages are binding. An answer citing only `[2]` listed every retrieved chunk as an unnumbered list, so the
visitor could not tell which link `[2]` meant. Lexical retrieval nearly always finds some chunks, so the "no answer"
path without chunks rarely applies; the model's own refusal has to be handled.

The default chat model `qwen3` is a thinking model. With current Ollama releases it ignores `think: false` and writes
its reasoning into the answer, without `<think>` tags that could be removed.

## What Changes

- The grounding rules tell the model to reply with exactly the configured "no answer" text, without citations, when
  the sources do not contain the answer.
- After the model finished, the answer's `[n]` citations are parsed. The `sources` event lists only the cited
  sources, with their original numbers. A refusal or an answer without citations gets an empty `sources` list and no
  notice.
- The widget lists sources numbered with their source number, so `[2]` in the text matches "2." in the list, and
  hides its launcher while the panel is open.
- The default chat model becomes `qwen3:4b-instruct-2507-q4_K_M`, a model without a thinking phase. The
  documentation states that the chat model must honour `think: false`.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `chat-api`: grounding rules, the content of the `sources` event and when the notice is sent.
- `frontend-widget`: numbered source list and the launcher while the panel is open.

## Impact

- `PromptBuilder`, `ChatService`, a new `CitationParser`, the widget element and its styles.
- The shape of the HTTP stream is unchanged; `sources` may now be empty or shorter after an answer. The ids keep
  matching the citations in the text.
- Sites that rely on the default chat model have to pull `qwen3:4b-instruct-2507-q4_K_M` in Ollama.
