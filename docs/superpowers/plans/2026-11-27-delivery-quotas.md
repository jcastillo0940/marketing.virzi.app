# Delivery Quotas Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Enforce configurable global and recipient-domain rate/concurrency quotas atomically through Redis before local newsletter transport.

**Architecture:** `DeliveryQuotaLimiter` runs one Redis Lua script that prunes rolling-window counters, checks global and recipient-domain capacity, checks concurrency, and reserves all counters atomically. `DeliverLocalNewsletter` records the reason and defers the existing durable outbox event if capacity is unavailable; a `finally` block releases only the concurrency lease.

**Tech Stack:** Laravel Redis connection, Redis Lua, PHP, SQLite/MySQL, PHPUnit, Vue/Inertia.

**Spec:** `D:\Downloads\SC_Email_Marketing_CODEX.md`, sections 11.2–3 and 11.10.

## Global Constraints

- Local/test must remain synthetic `.test` only and capture transports only.
- No external mail or Magento integration is permitted.
- Persist timestamps in UTC; business UI dates use `America/Panama`.
- A denied quota defers; it never sends or drops pending delivery.
- Quota state must be distributed and atomic across workers in Redis.

## Review Focus

- Global and domain caps both available: one Lua execution reserves both.
- One cap is full: no other counter is consumed and a retry time is returned.
- Concurrent lease is full: delivery defers; lease expiry permits safe recovery.
- Job exits or mailer throws: concurrency lease releases while speed quota remains counted.
- Quota deferral followed by pause/cancel/resume: pending state and due time remain respected.

---

### Task 1: Redis quota reservation and configuration

**Files:** `config/campaigns.php`, `.env.example`, `app/Domain/Campaigns/DeliveryQuotaLimiter.php`, `tests/Unit/DeliveryQuotaLimiterTest.php`.

- [x] Write tests for Lua allowed/denied results, arguments, global/domain keys, retry time and config defaults.
- [x] Run tests and verify they fail because the limiter does not exist.
- [x] Implement one Lua reservation for per-second/minute/day and concurrent limits in global/domain scopes.
- [x] Run focused unit tests; Redis runtime behavior remains an explicit Docker check.

### Task 2: Durable job deferral and operator visibility

**Files:** new migration for `deferred_reason`, `app/Jobs/DeliverLocalNewsletter.php`, `app/Domain/Campaigns/NewsletterOutbox.php`, `app/Http/Controllers/NewsletterController.php`, `resources/js/pages/Newsletters.vue`, `tests/Feature/ContactFrequencyTest.php` or new `DeliveryQuotaTest.php`.

- [x] Write a failing job test that denies quota, proves no mail was sent, and checks the pending delivery/outbox next-run time and reason.
- [x] Defer without consuming contact frequency; hold and release concurrent lease correctly around the mailer.
- [x] Reuse pause/cancel/recovery logic; expose deferred reason and local retry time in the run panel.
- [x] Run focused tests and PHP lint/static checks.

### Task 3: Documentation and final verification

**Files:** `docs/ARCHITECTURE.md`, `docs/OPERATIONS.md`, `docs/IMPLEMENTATION_STATUS.md`, this plan, `docs/superpowers/sdd/2026-11-27-delivery-quotas/progress.md`.

- [x] Run `composer test`, `npm run check`, `npm run types:check`, `npm run build`, `docker compose config --quiet`, and `git diff --check`.
- [x] Apply migration to isolated local SQLite and verify `/login` and scheduler.
- [x] Record Docker/Redis integration verification limits; no external provider is enabled.
