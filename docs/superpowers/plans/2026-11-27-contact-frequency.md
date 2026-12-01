# Contact Frequency Limits Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Enforce atomic daily and weekly contact frequency limits across queued newsletter deliveries.

**Architecture:** A shared domain service reserves one frequency slot per delivery under a lock on its contact. Accepted and ambiguous outcomes retain the reservation; excluded outcomes release it. When full, the job restores the delivery to pending and reschedules its outbox event for the next America/Panama calendar boundary.

**Tech Stack:** Laravel 13, PHP 8.3+, MySQL/SQLite, Laravel Queue, PHPUnit.

**Spec:** `D:\Downloads\SC_Email_Marketing_CODEX.md`, section 11, rule 9.

## Global Constraints

- Defaults are 1 commercial send per contact per day and 3 per contact per week.
- Business period boundaries use `America/Panama`; database timestamps remain UTC.
- Local/test remains `.test` only with Mailpit/array capture; no external provider.
- A concurrent run cannot bypass contact-level reservations.
- Accepted/unknown outcomes are never retried and continue counting against limits.

## Review Focus

- Two workers for the same contact: row lock permits only one reservation within the cap.
- Daily and weekly cap reached together: retry time is the later boundary.
- Transport outcome `unknown`: reservation remains active to avoid repeat contact.
- Excluded/revoked consent before transport: reservation is released.
- Paused or cancelled run during a frequency deferral: no send occurs; resume re-arms only pending work.

---

### Task 1: Persist and calculate reservations

**Files:** new `database/migrations/2026_11_27_002200_create_contact_frequency_reservations.php`, `config/campaigns.php`, `app/Domain/Campaigns/ContactFrequencyLimiter.php`, `app/Domain/Campaigns/FrequencyReservationDecision.php`, `tests/Feature/ContactFrequencyTest.php`, `.env.example`.

- [x] Test defaults, idempotent reservation, daily/weekly thresholds, and release behavior.
- [x] Verify tests fail because reservation storage and limiter do not exist.
- [x] Add migration/indexes, timezone-aware calculation, contact row lock, configurable limits, release/consume APIs.
- [x] Run focused tests.

### Task 2: Enforce limits in one-recipient jobs

**Files:** `app/Jobs/DeliverLocalNewsletter.php`, `app/Domain/Campaigns/NewsletterOutbox.php`, `app/Domain/Campaigns/PublishNewsletterOutbox.php`, audience/newsletter tests.

- [x] Test daily cap defers the second concurrent campaign, keeps it pending, and later sends exactly once when the window opens.
- [x] Verify the test fails under current behavior, which sends the same contact again.
- [x] Reserve before transport under run/contact locks; consume accepted/unknown reservations; release excluded deliveries.
- [x] Store `deferred_until`, requeue the delivery outbox at the next eligible business window, and honor pause/cancel.
- [x] Test weekly cap, duplicate jobs, and stale submitting recovery.
- [x] Add a dedicated paused-then-resumed deferred delivery test.

### Task 3: Document and verify

**Files:** `docs/ARCHITECTURE.md`, `docs/OPERATIONS.md`, `docs/IMPLEMENTATION_STATUS.md`, this plan and progress ledger.

- [x] Run `composer test`, `npm run check`, `npm run types:check`, `npm run build`, `docker compose config --quiet`, and `git diff --check`.
- [x] Apply migration to isolated local SQLite and verify local health where available.
- [x] Record Docker/MySQL/Redis limitations and keep real sending disabled.
