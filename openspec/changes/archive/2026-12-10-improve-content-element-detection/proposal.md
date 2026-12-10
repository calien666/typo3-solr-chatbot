# Proposal

## Why

fluid_styled_content renders a content element with the frame "none" without a wrapper: an empty
`<a id="c{uid}"></a>` is followed by the header and the content as siblings. Chunking only reads text inside the
element whose `id` matches the pattern, so these elements produce no chunk, even on a site that uses nothing but the
core's templates. A translated element with a frame carries a second empty anchor `<a id="c{_LOCALIZED_UID}"></a>`
inside its wrapper, which is currently taken for a nested content element. Site packages that mark their elements
with a class or a `data-*` attribute instead of an `id` cannot be chunked at all.

The reports status for pages without chunks warns as soon as a single indexed page has no chunk. Pages with only a
plugin, a form or images legitimately have none, so every real site shows a permanent warning, and the status no
longer tells apart the case it exists for: a site package that renders no detectable content elements.

## What Changes

- Content elements are detected in two ways, both active by default:
  - **wrapper**: an element whose configured attribute (`id`, `class` or a `data-*` attribute) matches the pattern
    and that has content of its own;
  - **anchor**: an empty matching element marks where a content element starts; its content runs over the following
    siblings up to the next content element on the same level.
- An empty matching element at the start of a wrapper is an additional anchor of that wrapper, not a content
  element.
- The link anchor of a chunk is resolved separately from detection: the element's own `id`, else the `id` of its
  start anchor, else the nearest preceding `id`, each only if it matches the pattern; else none, and the chunk links
  to the page without fragment.
- Optional fallback: a page in which no content element is detected is split at its headings.
- Site settings: `solrChatbot.chunking.detection` (`auto`, `wrapper`, `anchor`),
  `solrChatbot.chunking.elementAttribute` and `solrChatbot.chunking.elementPattern`, which replaces
  `elementIdPattern`, plus `solrChatbot.chunking.headingFallback`.
- The reports status for pages without chunks becomes informational. It warns only when (almost) no indexed page of
  a site in a core has chunks.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `chunk-indexing`: content element detection, link anchors, heading fallback and the severity of the chunk status.

## Impact

- `ChunkExtractor`, `ChunkingConfiguration` and its factory, `ChunkDocumentFactory` (URL without fragment),
  `ChunkCoverageClient` and `ChunkCoverageStatus`, the site settings and labels, `INTEGRATOR.md` and
  `Documentation/`.
- `solrChatbot.chunking.elementIdPattern` is renamed to `solrChatbot.chunking.elementPattern`. No version of the
  extension has been released, so the rename needs no migration. If a release happens before this change, the rename
  becomes a `[!!!]` change, or the old name stays as an alias.
- Existing chunks change only when their pages are indexed again; the documentation tells integrators to re-index
  after updating.
- Out of scope: chunking records other than pages (change `add-record-chunk-sources`) and a backend view of the
  chunks (change `add-index-overview-module`).
