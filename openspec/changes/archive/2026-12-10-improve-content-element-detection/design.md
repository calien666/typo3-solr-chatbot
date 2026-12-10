# Design

## Context

`ChunkExtractor` parses the captured page HTML with `masterminds/html5` and treats every element whose `id` matches
`elementIdPattern` as a content element, reading the text inside it and skipping nested content elements. That
covers fluid_styled_content's framed elements only. Its layout `Default.fluid.html` renders, depending on the frame:

```html
<!-- frame other than "none" -->
<div id="c12" class="frame frame-default …">
    <a id="c34"></a>          <!-- only for a translated element: _LOCALIZED_UID -->
    <header>…</header>
    …
</div>

<!-- frame "none" -->
<a id="c12"></a>
<a id="c34"></a>              <!-- only for a translated element -->
<div class="frame-space-before-…"></div>
<header>…</header>
…
<div class="frame-space-after-…"></div>
```

## Goals / Non-Goals

**Goals:**

- Both frame variants and translated elements of fluid_styled_content are chunked without configuration.
- Site packages can describe their elements by `id`, `class` or a `data-*` attribute.
- The chunk status in the reports module stays calm on a healthy site.

**Non-Goals:**

- Detecting content elements from the database instead of the rendered HTML.
- A CSS selector language. One attribute and one regular expression cover the known site packages.

## Decisions

- **Matching.** An element matches when the value of `elementAttribute` matches `elementPattern`. For `class`, each
  class name is matched on its own, so `/^ce-[0-9]+$/` matches `class="ce ce-12"`. The default stays `id` and
  `/^c[0-9]+$/`.
- **Wrapper or anchor.** A matching element that contains text or non-matching elements is a wrapper. A matching
  element without text and without child elements is an anchor. `detection: auto` uses both, `wrapper` ignores
  anchors as boundaries, `anchor` treats every matching element as a boundary and reads its content from the
  following siblings.
- **Extent of an anchored element.** The siblings after an anchor, up to the next sibling that matches or contains a
  match, or the end of the parent. Several anchors in a row with nothing but whitespace between them form one start;
  the first one names the element. The space-before and space-after `div`s of fluid_styled_content contain no text
  and therefore add nothing.
- **Anchors inside a wrapper.** An anchor that comes before any text of its wrapper belongs to the wrapper. Any other
  anchor inside a wrapper starts a nested content element, as a matching child element does today, and the wrapper
  becomes a container.
- **Link anchor.** Resolved after detection: the `id` of the wrapper, else the `id` of the start anchor, else the `id`
  of the nearest element before the content element in document order, each only if the `id` matches
  `elementPattern`. An arbitrary `id`, such as that of a form field or a heading, never becomes a link anchor. Without
  anchor, `chunkAnchor_stringS` is empty and the URL is the page URL. The chunk document id does not depend on the
  anchor; it already uses the chunk's position.
- **Heading fallback.** With `headingFallback: true`, a page without any detected content element is split at its
  `h1`–`h6` inside the search markers; each heading starts a section whose link anchor follows the same rule (a
  matching `id` of the heading or the nearest preceding matching `id`), so it usually has none. Off by default,
  because a page without detected elements usually points to a wrong pattern, which the fallback would hide.
- **Settings.** `elementIdPattern` becomes `elementPattern`, since it no longer always applies to `id`. The factory
  validates `detection` against its three values and `elementAttribute` against `id`, `class` and `data-*` names.
- **Chunk status.** Per site and core, the status runs two bounded queries: the number of page documents of the site
  (`rows=0`) and the page documents without chunks (`rows=5`, as today). The status is OK when every page document has
  chunks, INFO with the number and up to five URLs when some have none, and WARNING when at most 10 % of the page
  documents have chunks. The threshold is fixed; it only has to separate "a few pages without text" from "nothing
  is detected".

## Risks / Trade-offs

- An anchor followed by unrelated markup on the same level (a navigation inside the search markers) adds that text to
  the preceding element → the extent ends at the next match or the end of the parent, and the search markers already
  exclude the page frame. The fixtures cover fluid_styled_content and one custom site package.
- `detection: auto` could read an empty `<div id="c12"></div>` rendered by a plugin as an anchor → its extent ends at
  the next element, so at worst a short chunk is merged into its neighbour by the minimum length.
- Renaming the setting breaks configurations written against the unreleased version → acceptable before the first
  release, see the proposal.
