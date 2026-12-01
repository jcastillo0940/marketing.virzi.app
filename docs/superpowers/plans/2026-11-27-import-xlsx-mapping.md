# XLSX import and column mapping implementation plan

> **For agentic workers:** execute inline in this session using this task sequence.

**Goal:** Inspect and map CSV/XLSX columns before validating and importing contacts.

**Architecture:** `ContactCsv` exposes raw header/row inspection; `ContactXlsx` securely reads a bounded first worksheet; `ContactImportController` owns the mapping transition and persists only owner-scoped temporary rows until mapping completes. The existing chunked worker remains create-only and consent-independent.

**Tech Stack:** Laravel, PHP ZipArchive/SimpleXML, Vue/Inertia, MySQL, SQLite tests.

**Spec:** `docs/superpowers/specs/2026-11-27-import-xlsx-mapping-design.md`; master spec §7.

## Global Constraints

- No external transport in local/tests; no import grants consent or changes suppression.
- Limit upload to 1 MB, 1000 data rows, XLSX archive to 50 entries/10 MB expanded/100:1 compression.
- Owner-scope imports; remove temporary PII at map/cancel/complete/expiry.
- Keep existing chunked, resumable create-only worker semantics.

## Review Focus

- Unknown, duplicate, blank, and hostile headers must not bind to arbitrary model columns.
- XLSX macros, formulas, DTD/entity XML, malformed relationships, and expansion bombs are rejected.
- Date cells use explicit Excel date styles or ISO input; ambiguous values become row errors.
- Invalid mapping does not mutate preview or create contacts.
- Existing CSV inputs continue through mapping without silently changing recipient consent.

### Task 1: Raw inspection and map step

**Files:** `ContactCsv.php`, new `ContactXlsx.php`, migration for import headers/mapping, controller and route; tests `ContactImportTest.php`.

- [x] Add a failing XLSX mapping flow test.
- [x] Add `mapping` import state and owner-scoped header/raw data.
- [x] Parse CSV headers/raw cells and map/validate only after user submits field associations.
- [x] Verify legacy header aliases and unknown columns.

### Task 2: Safe XLSX reader

**Files:** new XLSX domain reader and XLSX fixture helpers.

- [x] Inspect ZIP central directory, enforce count/size/ratio limits, reject macros/formulas/DTD.
- [x] Resolve first worksheet safely, support shared/inline strings and explicit date styles.
- [x] Test macro, formula, malformed XML and expansion limit rejections.

### Task 3: Mapping UX and operations

**Files:** `Imports.vue`, routes, `OPERATIONS.md`, `UX-CONTRACT.md`, implementation status/progress.

- [x] Add column selects, default canonical guesses, row sample and accessible errors.
- [x] Support CSV/XLSX extension/MIME validation and confirm only after mapping.
- [x] Ensure cancel/expiry/completion remove temporary raw PII.
- [x] Run gates, apply MySQL migration, rebuild Compose and verify login/Mailpit/Redis.
