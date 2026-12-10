# Design

## Context

EXT:solr 14 registers its main module `searchbackend` with the page tree as navigation component and four Extbase
submodules (info, core optimization, index queue, index administration). Their controllers dispatch no events and
their templates are EXT:solr's, so this extension can neither extend nor override them. A module of its own with
`'parent' => 'searchbackend'` sits in the same menu and inherits the page tree.

## Goals / Non-Goals

**Goals:**

- See for one page and language exactly which chunks exist, per page document.
- See for one site how complete the chunks are, and which pages have none.

**Non-Goals:**

- Changing anything in Solr from the module.
- Showing the vector values or similarity scores.

## Decisions

- **Plain backend controller.** An `#[AsController]` PSR-7 controller registered through `routes` in
  `Configuration/Backend/Modules.php`, rendered with `ModuleTemplateFactory` and the core `Module` layout, with a
  docheader holding the language menu and a reload button. No Extbase, no TypoScript. Reads go through a dedicated
  `IndexOverviewClient` on EXT:solr's connection, which returns DTOs; the controller only parses the request
  (page id, language, page number) and passes typed values on.
- **Access.** `'access' => 'user'`, like EXT:solr's submodules. The controller shows nothing for a page the user
  cannot read (`BackendUtility::readPageAccess()`), and only languages the user may edit.
- **Page view.** Query `type:pages AND uid:<page> AND siteHash:"<hash>"` on the core of the selected language:
  page documents without `isChatbotChunk_boolS:true`, at most 20 (one per user group combination); then the chunks
  of those page documents by `chunkPageDocument_stringS`, fields `id`, `chunkAnchor_stringS`, `title`, `url`,
  `content` length, paginated by 50.
- **No vector presence.** The feasibility test showed that Solr 10.0 refuses both `vector:[* TO *]` ("Range Queries
  are not supported for Dense Vector fields") and `vector:*` ("Field Queries are not supported"), and EXT:solr's
  schema declares `vector` with `stored="false"`, so it cannot be returned either. The module shows neither a vector
  column nor a count of chunks without vector. The test stays as a guard and fails once Solr supports such a query.
- **Site view.** For a site root page, per core of the site: three `rows=0` counts (page documents, chunks, page
  documents without chunks with the join used by the chunk status), and the page documents without chunks of the
  selected language with `start`/`rows=20`. Lists show previous and next links with "page x of y", computed from
  Solr's `numFound`.
- **Status link.** `ChunkCoverageStatus` adds a link to the module for the site root page to its INFO and WARNING
  messages.
- **AGENTS.md.** A new subsection in section 5:

  > ### Backend modules
  >
  > - Plain PSR-7 controllers with `#[AsController]`, registered in `Configuration/Backend/Modules.php`, rendered with
  >   `ModuleTemplateFactory` and the core `Module` layout, with a docheader. No Extbase and no TypoScript in the
  >   backend.
  > - Reads through `QueryBuilder` or the extension's Solr clients, writes through `DataHandler`; records are edited
  >   in FormEngine (`record_edit`) with a `returnUrl`, never in custom forms.
  > - Core components and CSS classes only; no custom styles where the backend has a component.
  > - Every Solr query of a module is bounded (`rows`) and paginated.

## Risks / Trade-offs

- EXT:solr could rename `searchbackend` → the identifier is checked in a functional test against the installed
  EXT:solr, so an update that renames it fails CI.
- A user with page access can read the chunk texts of restricted pages in the backend → the same user can already
  read those pages' content elements; the module adds no access beyond the page tree.
- The documentation has no screenshot of the module → a screenshot needs a backend with a reachable Solr, which
  neither CI instance has; it can be added to `Documentation/` later from a real instance.
