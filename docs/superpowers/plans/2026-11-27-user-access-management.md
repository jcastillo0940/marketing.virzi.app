# User Access Management Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let administrators invite, edit, suspend, reactivate, and revoke sessions for internal users from the panel while preserving server-side role gates and an always-accessible verified administrator.

**Architecture:** Keep the existing enum roles and `User::allows` policy contract. Add an account active flag and web/login enforcement, then an admin-only controller for account lifecycle, notification delivery, and sanitized audit entries. The Inertia users screen will use the existing table and form patterns with explicit invitation, loading, validation, and confirmation states.

**Tech Stack:** Laravel 13, PHP 8.4, Fortify, Inertia 3, Vue 3, TypeScript, MySQL 8.4, PHPUnit, Mailpit.

**Spec:** `docs/superpowers/specs/2026-11-27-user-access-management-design.md`; master identity requirements `D:\Downloads\SC_Email_Marketing_CODEX.md`, sections 5 and 21.

## Global Constraints

- Keep Laravel, Vue, Inertia, TypeScript, MySQL, Redis, and Docker Compose.
- Persist timestamps in UTC; `America/Panama` remains the commercial timezone.
- Local and test accounts use synthetic `.test` email only; notifications are captured by Mailpit/array, with no external transports.
- Keep public registration closed and enforce `identity.manage` server-side on every management action.
- TOTP stays optional per the user's explicit instruction; Magento stays out of phase 1.
- Do not put passwords, reset/verification tokens, PII, or mail exception messages in audit properties or client props beyond the administrator-authorized directory fields.

## Review Focus

1. Two admins changing access concurrently must not remove the final verified active admin — lock the admin set before checking in Task 3 and test the last-admin boundary.
2. Partial/failed invitation mail must leave a recoverable unverified account, never expose the reset token or exception — test creation/resend in Task 3.
3. A previously authenticated suspended account must lose its web session, while public email verification/password reset remains usable — test active middleware in Task 2.
4. Self-role/status changes and non-admin management requests must be rejected by the server — test Tasks 2 and 3.
5. Local real-domain addresses must be rejected and audit records must not contain email/password/token — test Task 3.

---

### Task 1: Active account state and sign-in enforcement

**Files:**

- Create: `database/migrations/2026_11_27_002400_add_active_state_to_users.php`
- Create: `app/Http/Middleware/EnsureActiveAccount.php`
- Modify: `app/Models/User.php`
- Modify: `app/Providers/FortifyServiceProvider.php`
- Modify: `bootstrap/app.php`
- Test: `tests/Feature/IdentityManagementTest.php`

**Interfaces:**

- Adds `User::$is_active` (boolean, default `true`).
- `EnsureActiveAccount::handle(Request $request, Closure $next): Response` logs out and invalidates an authenticated inactive user's current session, then continues as a guest so public verification/reset routes still work.
- Fortify authenticates only an active user whose password hash matches; all other cases retain the generic login failure.

- [x] **Step 1: Write failing tests** for inactive credentials rejected at `/login`, inactive authenticated session logged out before `/dashboard`, and active unverified user still able to reach the verification notice.
- [x] **Step 2: Run `php artisan test --filter=IdentityManagementTest`** and confirm these cases fail for missing active-state behavior.
- [x] **Step 3: Add migration, model cast, Fortify credential callback, and web middleware.** Migration defaults existing users to active.
- [x] **Step 4: Rerun focused tests** and confirm all three pass without weakening email verification or public password reset.

### Task 2: Admin account directory and policy data

**Files:**

- Create: `app/Http/Controllers/UserManagementController.php`
- Modify: `routes/web.php`
- Modify: `app/Domain/Identity/Role.php`
- Modify: `app/Http/Middleware/HandleInertiaRequests.php`
- Test: `tests/Feature/IdentityManagementTest.php`

**Interfaces:**

- `UserManagementController::index(Request $request): Inertia\Response` returns paginated users, search term, active state, role label/capability descriptions, and only safe directory fields.
- Adds filtered GET `/users?q=...&page=...` while preserving query in pagination.
- Shares one-time `flash.success` and `flash.warning` messages for complete and partial invitation outcomes.

- [x] **Step 1: Write tests** for admin-only list/search, pagination, safe props (no password/TOTP/reset/session values), and 403 for non-admins.
- [x] **Step 2: Run the focused tests** and verify the search/props contracts.
- [x] **Step 3: Implement the directory query and safe role metadata.** Search normalized name/email with bound query terms; keep server pagination at 25 rows.
- [x] **Step 4: Rerun focused tests** and verify query values remain in paginator links.

### Task 3: Invite, edit, suspend, reactivate, and revoke sessions

**Files:**

- Modify: `app/Http/Controllers/UserManagementController.php`
- Modify: `routes/web.php`
- Modify: `routes/console.php` only if a shared session-revocation helper is extracted from `identity:revoke-sessions`
- Test: `tests/Feature/IdentityManagementTest.php`

**Interfaces:**

- `store(Request $request): RedirectResponse` at `POST /users` creates an active, unverified user with a random unusable password, then sends email-verification and reset links.
- `update(Request $request, User $user): RedirectResponse` at `PATCH /users/{user}` updates normalized name/email/role; changed email clears verification and reissues invitation links.
- `setStatus(Request $request, User $user): RedirectResponse` at `PATCH /users/{user}/status` suspends/reactivates and revokes sessions on suspension.
- `resendInvitation(Request $request, User $user): RedirectResponse` at `POST /users/{user}/invitation` reissues links only while unverified; route throttle is 5/minute.
- `revokeSessions(Request $request, User $user): RedirectResponse` at `POST /users/{user}/revoke-sessions` revokes sessions independently and rotates `remember_token`.
- All actions require `auth`, `verified`, and `can:identity.manage`; local/test validation requires a `.test` email domain.

- [x] **Step 1: Write tests** for invitation notifications, non-`.test` rejection, email-change verification reset, throttled password-link recovery, session revocation, inactive login, self-role/status rejection, and last verified admin protection.
- [x] **Step 2: Run the focused tests** and verify account authorization, validation, and lifecycle behavior.
- [x] **Step 3: Implement transactional account mutations and audit.** Lock the set of active verified admins before an operation that could leave none. Keep invitation mail outside the account transaction; on partial failure persist the unverified account, show a warning, and allow resend. Never render or log secrets.
- [x] **Step 4: Rerun focused tests** and confirm mutation/audit/notification behavior.

### Task 4: Accessible account management screen

**Files:**

- Modify: `resources/js/pages/Users.vue`
- Modify: `UX-CONTRACT.md` if the user/account interaction contract changes
- Test: `tests/Feature/IdentityManagementTest.php` (Inertia response and flash behavior)

**Interfaces:**

- `Users.vue` receives `users`, `filters`, `roles`, and `flash` props from Task 2.
- Uses an inline create/edit form patterned after `Branches.vue`, a server-backed search field, and explicit confirmation dialogs for suspend/reactivate and revoke-sessions actions.

- [x] **Step 1: Extend backend response tests** for the data needed by the screen and flash outcomes.
- [x] **Step 2: Run focused tests** and verify the response contract before changing Vue.
- [x] **Step 3: Implement list, search, create/edit form, role capability helper text, pending invitation state, suspend/reactivate confirmation, and revoke-session confirmation.** Keep buttons semantic, show inline errors, loading/disabled states, and preserve list/search context.
- [x] **Step 4: Run `npm run check`, `npm run types:check`, and `npm run build`.** Review the page code alongside `Branches.vue` and `Profile.vue` for matching feedback and form behavior. Visual browser review remains pending.

### Task 5: Full verification and handoff

**Files:**

- Modify: `docs/IMPLEMENTATION_STATUS.md`
- Modify: `docs/OPERATIONS.md`
- Modify: `README.md` if a new local setup step is required

- [x] Run `composer test`; expected: all backend tests pass, Pint passes, PHPStan reports zero errors.
- [x] Run `npm run check`, `npm run types:check`, `npm run build`, and `git diff --check`; expected: all exit 0.
- [ ] In the live local stack, verify admin access, invitation capture in Mailpit, denial for suspended login/session, and unchanged `APP_PORT=8083`; run Docker PHPUnit only with SQLite-in-memory, `APP_ENV=testing`, `MAIL_MAILER=array`, and array cache/session/queue.
- [x] Record exact counts/results, remaining dynamic-role/branch-scope gaps, and any BuildKit limitation in `docs/IMPLEMENTATION_STATUS.md`.

## Scope Review

This plan completes account lifecycle using the application's current five-role contract. It deliberately does not claim the master specification's editable role-permission catalog or branch-scope administration; those remain separate identity/audience tasks and must be implemented before phase 1 is called complete.
