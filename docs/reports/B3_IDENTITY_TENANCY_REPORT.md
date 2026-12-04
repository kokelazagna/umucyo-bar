# B3 – Identity & Tenancy Report

**Date:** 2026-12-04
**Branch:** `phase-4-b1-laravel-foundation`, on top of `05d29fc` (B2, local and not pushed)
**Status:** built and tested on the **copies only**. **Committed on owner approval ("Commit B3 (no push)"), not pushed.**
**Approval:** owner, "Approve all B3 decisions as recommended, start B3" (D-025). This
covers P-014…P-018 and rehash-on-login off until the cutover.
**Plan followed:** `B3_OWNER_DECISIONS_2026-12-04.md` §8.

Labels: **[V]** verified by command.

## 1. What was done

| Step | Result |
|---|---|
| 1. Decisions | `DECISIONS.md`: **D-025** plus the table "B3 decisions" with **P-014…P-018**, using the approved wording |
| 2. Backup | `C:\umucyo-backups\2026-12-04_b3_pre_umucyo_dev.sql` (`--single-transaction`, ends "Dump completed"), SHA-256 `1ea789da…aad9` in `.sha256`. **Restore check:** loaded into the new isolated database `umucyo_b3_restorecheck_test` (with the `CREATE DATABASE`/`USE` lines removed so `umucyo_dev` could not be touched). All 32 tables have identical row counts, and `CHECKSUM TABLE` is identical for users, products and audit_logs [V] |
| 3. Migrations | M1 `2026_12_04_000001_create_organization_user_table` (+ idempotent backfill) and M2 `2026_12_04_000002_create_platform_admins_table`. Applied to `umucyo_laravel_test`, then `umucyo_dev`. Previewed with `--pretend` first. `down()` refuses |
| 3. Verification (umucyo_dev) [V] | users 4 = memberships 4 (owner, manager, cashier, stock_manager in organization 1, all active); 0 users without a matching membership; 0 orphan organizations; `platform_admins` empty; 81 FKs (76 + 5); every pre-existing table has the same row counts as the backup |
| 3. Schema dump | `platform/database/schema/mariadb-schema.sql` regenerated: +47 lines (two `CREATE TABLE`s + migration rows), 0 `DROP` |
| 4. Models | `Membership` (`organization_user`; not globally scoped, because it is read before a context exists; every lookup goes through `forUser()`; never deleted), `PlatformAdmin` (own `Authenticatable`, `password_hash`, mass assignment limited to name/username/email, never deleted), enums `MembershipStatus`, `PlatformAdminStatus`, `User::memberships()`, `Organization::memberships()`, `MembershipFactory` |
| 5. Tenant login | `POST /api/v1/auth/login`, `POST /auth/logout`, `GET /auth/me`, `POST /auth/organization` (switch). Sanctum session cookie (D-020) |
| 6. Middleware | `tenant` group = `EnsureActiveMembership` + `SetTenantContext` |
| 7. Role matrix | `App\Support\Auth\Abilities`: 20 abilities copied from the legacy `require_role`/`has_role` calls (file:line in the code), owner always allowed, unknown abilities denied. One Gate per ability uses the role of the **current membership**. `Policies\Concerns\ChecksOrganization` provides the ownership half that B4+ Policies use |
| 8. Platform | Guard/provider `platform` (P-017); `POST /api/v1/platform/auth/login`, `POST /platform/auth/logout`, `GET /platform/me`; `platform.active` middleware; command `umucyo:platform-admin:create` (password prompted twice, min 12, hashed; the only way to create an admin) |
| Extra | `umucyo:reconcile-memberships` (adds missing memberships, **reports** role differences, never changes or deletes). Both new commands are added to the copy-only command guard. Sanctum bearer tokens are switched off (cookie only, D-020); before this, an `Authorization: Bearer` header would have caused a 500 because `personal_access_tokens` does not exist. `config/hashing.php` sets `rehash_on_login => false` |

## 2. Behaviour as ported (legacy W1) and deliberate differences

- **Login:** username **or** email (both globally unique, D-013), checked with
  `password_verify` against the legacy bcrypt hashes. The hash is **not** rewritten
  (D-025). `last_login_at` is updated (legacy `touch_last_login`).
- **Generic failures:** every failure (wrong password, inactive user, no usable
  membership, suspended organization, unknown user) answers 422 with the legacy message
  "Invalid username or password.".
- **Audit:**
  - `login_failed` is a platform event (organization NULL, details `username: …`), as in
    legacy;
  - `login`, `logout` and `organization_switched` are written with the organization.
- **Session:**
  - regenerated at login and at an organization switch;
  - CSRF token regenerated;
  - logout is POST only (legacy logout works by GET, audit finding);
  - 30-minute idle lifetime (B1.1).
- **Every request:**
  - the user row is re-read by the guard;
  - an inactive user is logged out (403);
  - the session's membership must be the user's own, active, and in an active
    organization (otherwise 403).

  The organization comes **only** from the session: `?organization_id=` or an
  `X-Organization-Id` header are ignored [V test].
- **Throttling:**
  - tenant login: 5 failures per minute per login + IP;
  - platform login: 3 failures per minute;
  - plus the existing API limit of 60/min.
- **Deliberate difference 1:** legacy looks users up only in organization 1 before a
  context exists (`find_user_by_username` fallback). Laravel uses memberships, so a user
  of another organization can log in. The real DB today has 4 users, all in
  organization 1.
- **Deliberate difference 2:** if the default membership is suspended, Laravel signs the
  user into another active membership. Legacy has no memberships.

## 3. Tests (2026-12-04)

| Suite | Result |
|---|---|
| `php artisan test` (PHP 8.4.28, `umucyo_laravel_test`) | **92 passed, 1 skipped, 1 388 assertions** [V] (B2: 55 + 1 skipped). The skip is the known artifact-table one |
| New `Feature/Auth/LoginTest` (12) | username and email login with legacy hashes; no rehash; `last_login_at`; session id regenerated; 6 failure kinds all generic 422; legacy-style audit rows; throttle → 429 + `Retry-After`; default organization first; fallback membership; logout + audit; no session → 403; bearer token → 401 (not 500); validation |
| New `Feature/Auth/TenantSessionTest` (7) | organization only from the session (query/header ignored); 401 without auth; **cross-tenant:** a test-only scoped endpoint returns only the session organization's rows; deactivated user → 403 then logged out (401); suspended organization / membership → 403; switch to own membership (session regenerated, data follows, audited); switch to a foreign or suspended membership → 403 |
| New `Feature/Auth/RoleMatrixTest` (4) | the full matrix for manager/cashier/stock_manager against an independently written expected table; owner all; unknown or non-organization roles denied; Gates follow the **current** membership (manager in A, cashier in B); another user's membership grants nothing; ownership check vs `TenantContext` |
| New `Feature/Auth/PlatformAuthTest` (7) | own guard; tenant session → platform API 401; platform session → tenant API 401; tenant credentials rejected; disabled admin refused and logged out; throttle 3/min; no mass assignment of status/hash; never deleted; logout |
| New `Feature/Auth/CsrfTest` (3) | **real CSRF check** (a test-only binding switches off Laravel's unit-test bypass): POST without a token → 419; with the session token → 200; logout without a token → 419. Closes the B1.1 gap |
| New `Feature/Auth/IdentityCommandsTest` (4) | reconcile adds and is idempotent; reports role differences without changing them; create admin; weak or duplicate input refused |
| Updated B1/B2 meta-tests | `FoundationTest` still asserts exactly 31 legacy tables / 76 legacy FKs / 22 organization FKs, and now also the 2 B3 tables, 5 B3 FKs and the 3 migration rows. `SchemaMappingTest`: 32 models, 81 FKs, 28 enum columns; `Membership` is listed with `User` as not globally scoped |
| Pint | passed [V] |
| Test leftovers in `umucyo_laravel_test` | 0 rows [V] |
| Legacy suites, isolated `umucyo_live1011_test`, PHP 8.2.12 and 8.4.28 | cross-tenant 36/37 (known C5), reference **92/92**, login 15/15, acceptance 31/31, render 8/8 [V]. The fingerprint was regenerated with only the `generated` timestamp changed, then restored |
| Lint / path check | unchanged (pre-existing `tests/_test_head3.php`) / passed [V] |
| **Real `bar_management_db`** | 1 138 rows, column MD5 `977df49d…` (unchanged since B2), **no** `organization_user`/`platform_admins`/`migrations` [V] |
| 10.4 fallback | last update 2026-11-27 22:44:39 (unchanged) [V] |

**Test-harness note:** inside one test, Laravel keeps the auth guards (and their cached
user) between simulated requests. Production builds them fresh for every request. Tests
that change a user between requests call `nextRequest()` (forget guards) to reproduce
production. The middleware itself was not weakened.

## 4. Not done / open

- **Real DB:** M1/M2 are applied only at the approved cutover (P-018).
- **`umucyo_b3_restorecheck_test`:** the restore-check database created in step 2 stays in
  place. Dropping it needs approval (P-015).
- **No business endpoints and no per-model Policies yet.** They arrive with B4. B3 provides
  the Gates, the ownership trait and the tenant middleware.
- **Not implemented in B3:**
  - invitations and membership management UI/API (B11);
  - platform organization endpoints (B11);
  - 2FA / IP allow-list for SUPER_ADMIN (future, P-017 leaves room).
- **C-4 resolved:** the legacy report registry (`report_service.php:29-43`) has **15**
  reports. The execution map is updated.
- **Still pending from before:**
  - push of `05d29fc`;
  - clean-up of the two artifact `migrations` tables;
  - MariaDB 10.11 as a Windows service.

## 5. Files (in the B3 commit)

- **New in `platform/`:**
  - `app/Console/Commands/{ReconcileMemberships,CreatePlatformAdmin}.php`;
  - `app/Enums/{MembershipStatus,PlatformAdminStatus}.php`;
  - `app/Http/Controllers/Auth/{SessionController,SessionPayload}.php`;
  - `app/Http/Controllers/Platform/PlatformSessionController.php`;
  - `app/Http/Middleware/{EnsureActiveMembership,SetTenantContext,EnsureActivePlatformAdmin}.php`;
  - `app/Http/Requests/Auth/LoginRequest.php`;
  - `app/Models/{Membership,PlatformAdmin}.php`;
  - `app/Policies/Concerns/ChecksOrganization.php`;
  - `app/Services/AuditLogger.php`;
  - `app/Support/Auth/{Abilities,LoginThrottle}.php`;
  - `app/Support/Tenancy/CurrentMembership.php`;
  - `config/hashing.php`;
  - `database/factories/MembershipFactory.php`;
  - 2 migrations;
  - `tests/Feature/Auth/*` (7 files).
- **Changed in `platform/`:**
  - `app/Models/{User,Organization}.php`;
  - `app/Providers/AppServiceProvider.php`;
  - `bootstrap/app.php`;
  - `config/auth.php`;
  - `routes/api.php`;
  - `database/schema/mariadb-schema.sql`;
  - `tests/Feature/FoundationTest.php`;
  - `tests/Feature/Models/SchemaMappingTest.php`;
  - `README.md`.
- **Docs:**
  - `DECISIONS.md`;
  - `PROJECT_STATUS.md`;
  - `CLAUDE.md` §2;
  - `docs/migration/DATABASE_ADOPTION_PLAN.md` §7;
  - `docs/architecture/{TENANCY,SECURITY}_ARCHITECTURE.md` (status line);
  - `docs/reports/B2_B12_EXECUTION_MAP.md`;
  - `B3_OWNER_DECISIONS_2026-12-04.md`;
  - `HANDOFF_FOR_NEXT_PROMPT_2026-12-04.md`;
  - this report.

No legacy app file, protected file or the real database changed.

## 6. Approvals now required

1. ~~Commit B3~~: given ("Commit B3 (no push)"). Push is separate.
2. **B4 start** (master data API: categories, units and price history, products,
   suppliers, customers), which needs no new owner decision according to the map.
3. Optional: drop `umucyo_b3_restorecheck_test` and the two artifact `migrations` tables.
