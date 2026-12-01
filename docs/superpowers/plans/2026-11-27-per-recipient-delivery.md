# Per-Recipient Newsletter Delivery Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Process each newsletter recipient in its own queued job using durable per-delivery outbox events.

**Architecture:** A `campaigns` preparation job scans pending delivery IDs in batches of 100 and records idempotent outbox rows. A `mail` job atomically claims and handles one delivery. Recovery reopens only pending delivery intents and preserves accepted/unknown results.

**Tech Stack:** Laravel 13, PHP 8.3+, Laravel Queue, MySQL/SQLite, PHPUnit.

**Spec:** `D:\Downloads\SC_Email_Marketing_CODEX.md`, sections 11, 18, 20 and 21.

## Global Constraints

- UTC persistence; `America/Panama` for commercial scheduling.
- Local/test only; synthetic `.test` contacts and Mailpit/array capture.
- No real provider, DNS, deployment, Magento or external send.
- Do not store recipient PII in queue/outbox payloads or exception text.
- Revalidate consent and suppression immediately before each send.

## Review Focus

- Duplicate jobs: only one job can claim a pending delivery.
- Pause/cancel during fanout: no new delivery job may submit a message.
- Crash after queue publication: recover pending messages but never `accepted` or `unknown`.
- Large audience: preparation holds at most 100 IDs per transaction.
- Consent revoked after approval: delivery is excluded at send time.

---

### Task 1: Fan out durable per-delivery intents

**Files:** `app/Domain/Campaigns/NewsletterOutbox.php`, `PublishNewsletterOutbox.php`, new `app/Jobs/PrepareNewsletterRun.php`, tests in `NewsletterOutboxTest.php`.

- [x] Test that preparation creates one outbox event per pending delivery and dispatches one-recipient jobs on `mail`.
- [x] Verify the new test failed because the publisher still dispatched the run-level job.
- [x] Add batched idempotent delivery event insertion and route publisher job types to `campaigns`/`mail` queues.
- [x] Run focused tests.

### Task 2: Process one claimed delivery per mail job

**Files:** `app/Jobs/DeliverLocalNewsletter.php`, `NewsletterRunController.php`, run/suppression tests.

- [x] Test a single job processes one eligible `.test` delivery and a duplicate job cannot resend it.
- [x] Verify the test failed because the current run-level job sent both queued recipients.
- [x] Change the job to claim by delivery ID, revalidate the live audience, preserve `unknown`, and complete the run only when no pending/submitting deliveries remain.
- [x] Update pause/cancel/resume and existing queue assertions for run-level preparation.
- [x] Run the focused campaign and outbox suite.

### Task 3: Recover and verify per-recipient delivery

**Files:** `PublishNewsletterOutbox.php`, `NewsletterOutboxTest.php`, `NewsletterRunTest.php`, architecture/operations/status documentation.

- [x] Test stale-run recovery reopens pending delivery intents but not accepted/unknown rows; verify pause/resume re-arms pending delivery events.
- [x] Serialize final run completion under a run-row lock and verify completion after the last single-recipient job.
- [x] Update stale recovery and cancellation to cover per-delivery outbox records.
- [x] Run `composer test`, frontend check/types/build, `docker compose config --quiet`, and `git diff --check`.
- [x] Record actual Docker/MySQL/Redis integration limitations.
