# Campaign Reports Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Provide authorized, privacy-safe campaign reports with historical segmentation snapshots, honest metrics, URL filters, and aggregate CSV export.

**Architecture:** Store immutable gender and branch snapshots per delivery at approval. A report service builds one scoped query for the screen and CSV, while server middleware/policies authorize reports and restrict branch users to assigned branches. Vue renders only aggregates and uses existing design primitives.

**Tech Stack:** Laravel 13, PHP, SQLite/MySQL, Inertia, Vue 3, TypeScript, existing Tailwind/Vite.

**Spec:** `docs/superpowers/specs/2026-11-27-campaign-reports-design.md`; `D:\Downloads\SC_Email_Marketing_CODEX.md` §5, §12–13.

## Global Constraints

- Persist timestamps in UTC; display business dates in `America/Panama`.
- Use synthetic data and local capture only; external mail transport remains disabled.
- Apply authorization and branch scope on the server for page and export.
- Do not export PII or infer delivery, opens, costs, revenue, or ROI from unsupported data.
- Keep the implementation in the current Laravel/Vue/Inertia/TypeScript stack; no Magento integration.

## Review Focus

- Branch users with no assigned scope see no rows; test page and CSV.
- Multi-branch contacts do not inflate the overall unique total; test a campaign with overlapping branch snapshots.
- A zero delivered-confirmed denominator renders N/D for rates; test no fabricated rate.
- Contact branch/gender edits after approval do not rewrite historical report filters; test immutable snapshots.
- Invalid or inverted date filters cannot broaden queries; test validation and query bounds.

---

### Task 1: Delivery segmentation snapshots

**Files:** Add migration for gender snapshot and normalized branch snapshots; modify `app/Http/Controllers/NewsletterRunController.php`; test `tests/Feature/CampaignReportTest.php`.

**Interfaces:** Approval writes one delivery row per recipient and snapshot rows to `newsletter_delivery_branches`; missing branch is recorded with nullable branch ID and explicit label.

- [ ] Test approval stores gender and each current branch code/name for the recipient.
- [ ] Run focused test and observe expected failure.
- [ ] Implement transactional schema and batch-load branch snapshots during approval.
- [ ] Run focused test and confirm pass.

### Task 2: Report authorization and aggregation

**Files:** Modify `app/Domain/Identity/Role.php`, `app/Providers/AppServiceProvider.php`, and `routes/web.php`; add `app/Domain/Reports/CampaignReport.php`, `app/Http/Controllers/CampaignReportController.php`; test `tests/Feature/CampaignReportTest.php`.

**Interfaces:** `CampaignReport::filters(array $input, User $user): array`; `CampaignReport::summary(array $filters, User $user): array`; `CampaignReport::campaignRows(array $filters, User $user): LengthAwarePaginator`; `CampaignReport::csvRows(array $filters, User $user): iterable`; `CampaignReport::options(array $filters, User $user): array`.

- [ ] Test allowed roles, branch scope/no-scope, date validation, filters, metric denominators and privacy-safe output.
- [ ] Run focused tests and observe expected failures.
- [ ] Implement server-side scoped aggregates and CSV response without contact-level fields.
- [ ] Run focused tests and confirm pass.

### Task 3: Reports UI

**Files:** Add `resources/js/pages/Reports.vue`; modify `resources/js/components/AppSidebar.vue`; test backend response/rendering in `tests/Feature/CampaignReportTest.php`.

- [ ] Add authorized navigation, URL-preserving date/campaign/segment/branch/gender filters, metric summary, coverage notes, paginated campaign table, and aggregate CSV action.
- [ ] Run `npm run check`, `npm run types:check`, and `npm run build`.
- [ ] Confirm view distinguishes accepted simulation from provider-confirmed delivery and displays N/D for unsupported metrics.

### Task 4: Documentation and full verification

**Files:** Update `docs/IMPLEMENTATION_STATUS.md`, `docs/ARCHITECTURE.md`, `docs/SECURITY.md`.

- [ ] Run `composer test`, lint/format, PHPStan, frontend checks, types, build, `git diff --check`, and `docker compose config`.
- [ ] Record exact counts and Docker/SQLite/MySQL limitations in status docs.
- [ ] Audit report and CSV scope against role requirements and privacy acceptance criteria.
