# Task 1 brief — Active account state and sign-in enforcement

Source: `docs/superpowers/plans/2026-11-27-user-access-management.md`, Task 1.

## Contract

- Add `users.is_active`, boolean, default true for existing accounts.
- Add `User::$is_active` boolean cast.
- Fortify only accepts active account credentials; inactive and invalid users receive the same generic auth failure.
- `EnsureActiveAccount` runs after the web session middleware. If the request has an authenticated inactive account, log out, invalidate/regenerate the session token, and continue as guest so public verification and reset routes remain usable.
- TOTP remains optional. Registration remains closed.

## Tests (write first)

- `test_inactive_users_cannot_authenticate_with_valid_credentials`: valid password for an inactive account does not authenticate and response remains generic.
- `test_existing_session_for_inactive_user_is_invalidated`: authenticated inactive account cannot reach `/dashboard`, is guest after the request, and session is invalidated.
- `test_active_unverified_user_can_reach_verification_notice`: active unverified user may authenticate and is redirected to the verification notice.

## Verification

- Run focused `php artisan test --filter=IdentityManagementTest`; expect tests fail before implementation and pass after.
- Run Pint on changed PHP files and PHPStan after code.
- Record outputs in this ledger.
