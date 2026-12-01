# SDD progress — nested segment rules

- Design and plan: `docs/superpowers/specs/2026-11-27-nested-segment-rules-design.md` and `docs/superpowers/plans/2026-11-27-nested-segment-rules.md`.
- RED: nested-tree preview test failed because the endpoint only accepted the old flat list. The legacy flat-submission contract is retained alongside the new tree payload.
- Implemented: bounded tree validation, allowlisted fields/operators, Query Builder compilation, recursively nested Vue group editor, saved preview and newsletter preflight support, and legacy saved-rule normalization.
- Verification: `composer test` — 144/832, Pint and PHPStan (0 errors); frontend check (102 files), TS and Vite build pass; `git diff --check` and `docker compose config --quiet` pass.
- Runtime: Compose image rebuild succeeded and all services restarted. `/login`/Mailpit API HTTP 200, Redis PONG, app healthy. A transient 502 on the first `up` resolved on retry.
- Remaining scope: add real contact attributes/events before exposing their filters, add include/exclude relationships, edit/version existing segment definitions, live pre-save estimate, and manual browser visual review.
