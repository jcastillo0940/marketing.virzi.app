# Progress — delivery quotas

## Implemented

- Redis Lua reserves one slot atomically across global and recipient-domain rolling windows (second, minute, 24 hours) plus a concurrency lease. Redis TIME is the shared clock; Redis keys use a hash tag for one cluster slot and a SHA-1 domain key, never a recipient address.
- Config defaults are conservative: global 1/s, 60/min, 100/24h; per recipient domain 1/s, 20/min, 50/24h; one concurrent delivery, 120-second lease. All values are configurable via `.env` variables documented in `.env.example`.
- Before transport, the job revalidates consent, reserves contact frequency and quota, then uses only Mailpit/array capture. Quota denial releases frequency and defers pending delivery/outbox with `deferred_reason=quota`; Redis failure fails closed and retries after one minute. `finally` releases concurrency lease; speed counters remain.
- Campaign run panel displays the number deferred by frequency vs quota and next local retry time. Migration `2026_11_27_002300_add_deferred_reason_to_deliveries` applied to isolated SQLite.
- TDD verified RED→GREEN: initial quota job test failed because the mailable was sent; after integration it defers without sending. Redis Lua unit tests cover allow/deny, keys/arguments, retry conversion, release, and configuration defaults.

## Verification

- `composer test`: 127 tests / 707 assertions passed; Pint passed; PHPStan 0 errors.
- Focused suite: 31 tests / 187 assertions passed.
- `npm run check`, `npm run types:check`, `npm run build`, `docker compose config --quiet`, and `git diff --check` passed.
- SQLite migration applied; `/login` returned HTTP 200; `schedule:list` enumerated scheduled work.

## Remaining for this block

- Redis Lua execution under concurrent Redis workers and MySQL migration must be verified in Docker. Docker Desktop API permission was denied in this session, and host PHP has no Redis extension. PHPUnit uses an explicit testing-only quota bypass for feature workflows and mocks the Redis command contract for quota unit tests.
- SMTP/SES remains out of scope for this block; no external mail is enabled. Other phase 1 features remain listed in `docs/IMPLEMENTATION_STATUS.md`.
