# Contact tags implementation plan

> **For agentic workers:** implement inline using this task sequence and preserve the repository's local-only email constraints.

**Goal:** Let authorized users assign shared tags to contacts and use those tags in saved audience segments.

**Architecture:** A normalized shared `tags` table and `contact_tags` pivot back the existing contact form. The existing bounded segment tree validates tag IDs and compiles them to fixed `EXISTS`/`NOT EXISTS` relationship queries.

**Tech Stack:** Laravel, Inertia, Vue, TypeScript, MySQL, SQLite tests, Docker Compose.

**Spec:** `docs/superpowers/specs/2026-11-27-contact-tags-design.md`; master spec §§6, 8, 20–21.

## Global Constraints

- Keep permission checks in server routes/controllers.
- Preserve consent, global suppression, archived filtering, and local Mailpit-only delivery.
- Do not add Magento integration or seed fake production contacts.
- Keep UTC persistence and Spanish administrative UI.

## Review Focus

- Repeated labels with case/space variants must resolve to one stable tag.
- Removing tags from a contact must not remove the shared tag or impact other contacts.
- Missing `tags` during a partial update must not silently clear assignments.
- Negative filters must include contacts with no matching tag.
- Branch users must not receive tag names or mutate tag assignments.

### Task 1: Persistent tags and contact assignment

**Files:** migration, `app/Models/Tag.php`, `app/Models/Contact.php`, `ContactController.php`, `resources/js/pages/Contacts.vue`; tests in `ContactsTest.php`.

- [x] Write failing persistence/normalization test.
- [x] Run it and confirm tags table absence is the failure.
- [x] Add normalized shared tags and pivot; sync in same transaction as contact changes.
- [x] Add authorized props and comma-delimited accessible tag entry to existing form.
- [x] Verify focused and legacy contact/permission tests.

### Task 2: Tag rules in saved segments

**Files:** segment tree validator/compiler/controller, `SegmentRuleNode.vue`, `Segments.vue`; tests in `SegmentTest.php`.

- [x] Write failing nested negative tag rule.
- [x] Run it and confirm tags table absence is the failure.
- [x] Validate existing tag ID and add positive/negative relation predicates.
- [x] Supply tag choices only in authenticated segment builder and connect selector.
- [x] Verify nested precedence, invalid IDs, and saved recipient previews.

### Task 3: Documentation and release gates

**Files:** `UX-CONTRACT.md`, `docs/OPERATIONS.md`, `docs/IMPLEMENTATION_STATUS.md`, progress log.

- [x] Document tag field semantics and privacy scope.
- [x] Run suite, Pint, PHPStan, frontend check, TypeScript, build, Compose config and diff check.
- [x] Apply MySQL migration, rebuild/restart Compose and verify panel/Redis/Mailpit health.
