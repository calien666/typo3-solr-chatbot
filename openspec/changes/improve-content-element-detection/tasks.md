# Tasks

## 1. Configuration

- [x] 1.1 Unit tests first, then the settings `detection`, `elementAttribute`, `elementPattern` (replacing
      `elementIdPattern`) and `headingFallback` in `ChunkingConfiguration`, its factory, the site set and labels

## 2. Detection (unit tested)

- [x] 2.1 Fixtures for fluid_styled_content: frame "none", translated element with and without frame, a container
      holding both frame variants; a failing test for frame "none" first, then wrapper and anchor detection in
      `ChunkExtractor`
- [x] 2.2 Fixtures for a site package with a `data-*` attribute and one with class names, then attribute matching
- [x] 2.3 Unit tests, then link anchor resolution and the page URL without fragment in `ChunkDocumentFactory`
- [x] 2.4 Unit tests, then the heading fallback

## 3. Chunk status

- [x] 3.1 Functional tests against WireMock for OK, INFO and WARNING, then the page count query and the new severities
      in `ChunkCoverageStatus`

## 4. Integration

- [ ] 4.1 Integration test against Solr 10.0: a page with frame "none" elements and a translated page get chunks with
      their anchors

## 5. Documentation

- [ ] 5.1 `INTEGRATOR.md` and `Documentation/`: detection modes, attribute and pattern examples for custom site
      packages, heading fallback, the status severities, re-indexing after the update

## 6. Completion

- [ ] 6.1 All lanes of the AGENTS.md definition of green pass, including `integration`
- [ ] 6.2 `openspec validate improve-content-element-detection --strict` passes
- [ ] 6.3 Archive with `openspec archive improve-content-element-detection --yes` and commit the result
