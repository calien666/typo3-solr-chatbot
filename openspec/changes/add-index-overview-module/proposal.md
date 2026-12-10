# Proposal

## Why

When the chatbot cannot answer from a page, an integrator has no way to see what was indexed for it: which page
documents EXT:solr wrote for its languages and user groups, which chunks belong to each, where they link to and
whether Solr embedded them. The reports module only counts pages without chunks, and Solr's admin UI shows raw
documents without the page tree. Debugging content element detection or a missing vector means querying Solr by hand.

## What Changes

- A backend submodule "Chatbot chunks" inside EXT:solr's search module (`'parent' => 'searchbackend'`), so it
  appears next to EXT:solr's own submodules and uses the page tree of the main module.
- For a selected page and language: its page documents (one per user group combination) and per page document its
  chunks with link anchor, heading path and text length, with a clear note when a page document has no chunks.
  Solr 10.0 can neither query nor return the dense vector field, so vector presence is not shown.
- For a selected site root page: per Solr core the number of page documents, chunks, page documents without chunks
  and a paginated list of the page documents without chunks linking to their page view.
- All Solr queries are bounded and paginated.
- The reports status for pages without chunks links to this module.
- `AGENTS.md` gets rules for backend modules, so they hold before the repository is public.

## Capabilities

### New Capabilities

- `index-overview`: the backend view of page documents, chunks and chunk coverage.

### Modified Capabilities

- `chunk-indexing`: the chunk status links to the overview (added requirement).

## Impact

- New controller, Solr read client, Fluid templates, labels and `Configuration/Backend/Modules.php`.
- Read-only: the module never writes to Solr or the database. Re-indexing stays in EXT:solr's index queue module.
- Depends on EXT:solr's module identifier `searchbackend`, which EXT:solr 14 registers in its
  `Configuration/Backend/Modules.php`.
- Relies on change `improve-content-element-detection` for the status severities it links from.
- Out of scope: editing or deleting chunks, re-indexing from the module, statistics over time.
