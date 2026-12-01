# Progress — contact frequency limits

## Complete

- Added atomic, contact-locked reservations with 1/day and 3/week defaults.
- Added America/Panama calendar windows, UTC persistence, configurable caps, and delivery deferral in the durable outbox.
- Accepted and ambiguous outcomes consume reservations; excluded outcomes release them.
- Added recovery behavior so abandoned `submitting` deliveries become `unknown` and retain their frequency slot.
- Deferred counts and the next eligible local time appear in the campaign run panel.
- Applied `2026_11_27_002200_create_contact_frequency_reservations` to isolated local SQLite.
- Focused tests passed: `ContactFrequencyTest`, `NewsletterOutboxTest`, and `NewsletterRunTest` — 26 tests, 163 assertions. Coverage includes daily and weekly deferral, duplicate jobs, stale ambiguous recovery, and pause/resume of a deferred delivery.

## Verification

- Full `composer test`: 122 tests / 683 assertions passed, Pint passed, and PHPStan reported 0 errors.
- `npm run check`, `npm run types:check`, and `npm run build` passed. Docker Compose config and `git diff --check` passed.
- Local `schedule:list` works with SQLite and `CACHE_STORE=file`; `/login` responded HTTP 200.
- Docker daemon is inaccessible from this session. No MySQL, Redis, or Mailpit runtime verification was performed here.

## Remaining

- None for the contact frequency milestone. Other phase 1 requirements remain open in `docs/IMPLEMENTATION_STATUS.md`.
