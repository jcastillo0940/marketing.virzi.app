# Newsletter Outbox Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make queued newsletter simulations recoverable across Redis/worker interruption using a durable, idempotent MySQL outbox.

**Architecture:** Persist one minimal dispatch intent per newsletter run in the same transaction as each queued state transition. A publisher claims and dispatches outbox records to Laravel Queue; a scheduled recovery path retries failed or stale publication and uses the existing delivery claim/status model to avoid resending accepted or ambiguous messages.

**Tech Stack:** Laravel 13, PHP 8.3+, MySQL 8.4/SQLite tests, Laravel Queue/Redis, PHPUnit.

**Spec:** `D:\Downloads\SC_Email_Marketing_CODEX.md`, sections 11, 18, 20 and 21.

## Global Constraints

- Persist timestamps in UTC; business scheduling uses `America/Panama`.
- Local and testing can only use synthetic `.test` addresses and Mailpit/array capture.
- Do not enable external email, deploy, modify DNS or add Magento integration.
- Keep contact data and message bodies out of logs and queue-intent payloads.
- Operational transitions must be persisted, authorized in the server, and tested.

## Review Focus

- Redis unavailable at first publication: leave a retryable intent and never mark it published.
- Crash between queue publication and DB acknowledgement: tolerate duplicate job dispatch while preventing duplicate delivery.
- Stale publisher lease: reclaim it after its lease without exposing an exception or stranding the event.
- Stale run with a `submitting` delivery: mark it `unknown`, and never requeue that delivery.
- Pause/cancel before a pending outbox event is published: the worker must still honor run state and not send.

---

### Task 1: Persist newsletter dispatch intents

**Files:**

- Create migration `database/migrations/2026_11_27_002100_create_newsletter_outbox.php`
- Create `app/Domain/Campaigns/NewsletterOutbox.php`
- Test `tests/Feature/NewsletterOutboxTest.php`
- Modify `app/Http/Controllers/NewsletterRunController.php`
- Modify `routes/console.php`

**Interfaces:**

- `NewsletterOutbox::enqueueRun(int $runId): void` inserts the unique run dispatch event using the current DB transaction.
- Event key: `newsletter-run:{runId}:deliver`; payload: `{"run_id": runId}`; no recipient or message PII.

- [x] Write tests for transactional creation on send/schedule/resume, uniqueness on repeated actions, and no intent on invalid state.
- [x] Run focused tests and confirm the initial test failed because the outbox table was missing.
- [x] Add indexed outbox schema and enqueue calls to every transition to queued (HTTP send, due scheduler, resume).
- [x] Run focused tests and confirm all pass.

### Task 2: Publish and recover outbox events

**Files:**

- Create `app/Domain/Campaigns/PublishNewsletterOutbox.php`
- Create `app/Console/Commands/PublishNewsletterOutboxCommand.php` if project command conventions support it; otherwise register command in `routes/console.php`.
- Modify `app/Jobs/DeliverLocalNewsletter.php`
- Test `tests/Feature/NewsletterOutboxTest.php`

**Interfaces:**

- `PublishNewsletterOutbox::publishDue(int $limit = 100): int` claims and dispatches due events, returning successful publications.
- Claim statuses: `pending` → `publishing` → `published`; failures return to `pending` with bounded exponential backoff.
- Scheduled recovery reopens stale publishing leases and published events whose run is still queued and has had no job heartbeat for five minutes.

- [x] Add failure tests: Queue error leaves intent pending with sanitized error code; stale lease is reclaimable; successful event is published once under normal dispatch.
- [x] Confirmed queue failure leaves pending intent with generic code and backoff; stale lease is reclaimable.
- [x] Implement publisher, safe error/backoff, stale lease and queued-run recovery; schedule the publisher each minute.
- [x] Add job heartbeat updates and preserve unknown submissions without retry.
- [x] Run focused tests and confirm pass.

### Task 3: Verify existing campaign behavior and record the milestone

**Files:**

- Modify `tests/Feature/NewsletterRunTest.php` as needed
- Modify `docs/ARCHITECTURE.md`, `docs/OPERATIONS.md`, and `docs/IMPLEMENTATION_STATUS.md`
- Modify `.superpowers/sdd/2026-11-27-newsletter-outbox/progress.md`

- [x] Run `composer test`, `npm run check`, `npm run types:check`, `npm run build`, `docker compose config --quiet`, and `git diff --check`.
- [x] Record exact results and Docker daemon limitation; do not claim MySQL/Redis integration if unavailable.
- [x] Mark the plan and progress ledger complete only after all available gates pass.
