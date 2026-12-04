# B3 – Owner Decision Preparation (Identity & Tenancy)

**Date:** 2026-12-04
**Branch:** `phase-4-b1-laravel-foundation` @ `05d29fc` (B2, committed locally, **not pushed**;
one commit ahead of `origin`)
**Status:** decision preparation only. Nothing in this document is implemented.

**What was not done:**
- no migration, no schema or data change;
- no configuration change;
- no commit or push.

**What the owner must do:** approve or change §7, then B3 can start.

Labels: **[V]** verified today (read-only commands or code), **[R]** recommendation, **[A]** assumption.

**Sources:**
- `CLAUDE.md`, `DECISIONS.md` (D-010, D-013, D-014, D-019, D-020, P-006, P-007, P-009);
- `COMPLETE_MIGRATION_STATUS_2026-11-27.md` §9 and §13;
- `SECURITY_ARCHITECTURE.md`, `TENANCY_ARCHITECTURE.md`, `TARGET_ARCHITECTURE.md`;
- `B2_B12_EXECUTION_MAP.md` (B3 card), `B2_MODELS_REPORT.md`.

## 0. Facts that shape the decisions [V]

| Fact | Value |
|---|---|
| Real `bar_management_db` users | **4** (`owner`, `manager`, `cashier`, `stock_manager`, one each), all active, all in organization 1 `default` |
| Organizations | 2: `default` (4 users) and `te2` (0 users; test-data status undecided, P-008/D-011) |
| `roles` | 4 global rows: 1 owner, 2 manager, 3 cashier, 4 stock_manager. **Organization roles only**; no platform role exists |
| `users` table | `organization_id` and `role_id` **NOT NULL** + FK; `username` and `email` **globally unique** (D-013); `int unsigned` ids; `utf8mb4_unicode_ci`; no `remember_token` |
| SUPER_ADMIN | **No code and no data** (status report row 28). C5 (whole-DB backup/restore by any organization owner) stays open until it exists |
| Legacy sessions | PHP file sessions, idle timeout `APP_SESSION_LIFETIME` = 1800 s, re-checked every request (`sync_login`) |
| Laravel today | `SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`, 30-min session, Sanctum `guard => ['web']`, `statefulApi()`. No `config/hashing.php`, so Laravel defaults apply: bcrypt with 12 rounds and rehash on login |
| Server `sql_mode` | `NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION` (not strict). The Laravel connection matches it (B1.1) |
| Who uses Laravel | Nobody: Laravel runs only on `umucyo_dev` / `umucyo_laravel_test`. The live DB is refused in code. **No B3 migration touches the real DB**; that happens only at the approved cutover |

---

## 1. Decision 1 – SUPER_ADMIN architecture

D-010 says only SUPER_ADMIN may run full platform backups and restores. D-020 asks for "a
**dedicated** SUPER_ADMIN platform administration model". `SECURITY_ARCHITECTURE` §2 says it
is "not an organization role".

### Options

- **A. A flag on `users`**, e.g. `users.is_super_admin tinyint(1) NOT NULL DEFAULT 0`.
- **B. A separate platform-admin table.** Two variants:
  - **B1:** a grant table `platform_admins(user_id → users)`. An existing user is promoted.
  - **B2:** a dedicated platform identity: a `platform_admins` table with its own
    credentials and its own Laravel guard (`platform`). It is not linked to any
    organization.

  A "SUPER_ADMIN" row in the global `roles` table is **rejected** for every variant. Those
  roles are assigned per organization. An owner who can assign roles could then assign
  SUPER_ADMIN to themselves or others.

### Comparison

| Criterion | A. Flag on `users` | B1. Grant table → `users` | B2. Dedicated identity + guard |
|---|---|---|---|
| **Privilege-escalation risk** | Highest. The flag sits in the table that organization owners manage (legacy `user_model` updates users). One mass-assignment or legacy bug grants platform power | Medium. The power is not on `users`, but the platform admin is still an organization user, so a compromised tenant session is a platform session | **Lowest.** Separate login, session and guard. No organization UI or API can create or alter it. A tenant account can never become platform admin |
| **Platform vs. organization separation** | Mixed in one row | Partly separated | **Fully separated** (D-020 "dedicated") |
| **Legacy users compatibility** | Changes the legacy `users` table (a schema change the legacy app does not know about; `SELECT *` gains a column) | No change to `users` | **No change to `users`** |
| **Multi-organization membership (P-006)** | The flag ignores memberships | The admin must still hold `users.organization_id` (NOT NULL), so it belongs to some organization | Independent of organizations (`users.organization_id` NOT NULL is not a problem) |
| **Auditability** | One bit, with no who/when unless extra columns are added | `granted_by`, `granted_at`, `revoked_at` | The same plus its own login/logout audit events (`audit_logs` with `organization_id` NULL = platform event, already supported by D-023 and B2) |
| **Long-term SaaS** | Hard to extend (support staff, read-only operators, 2FA policy) | Extendable | **Best**: room for platform roles (support, billing later), mandatory 2FA and IP allow-listing without touching tenant auth |
| **Migration complexity** | 1 `ALTER TABLE users` (a business table) | 1 new table + FK | 1 new table + guard/provider config (small) |
| **Rollback** | Needs an `ALTER` back (destructive on a business table) or leaves a column | New table can be left unused | New table can be left unused; remove the guard routes |

### Recommendation [R]: **B2**, a dedicated `platform_admins` identity with its own guard

- **Matches the decisions:** D-010 and D-020 ("dedicated") and SECURITY_ARCHITECTURE ("not
  an organization role").
- **Smallest attack surface:** no tenant path leads to platform power, and the legacy
  `users` table is untouched.
- **Scope:** platform endpoints live under `/api/v1/platform/*`, use `auth:platform`, and
  are throttled more strictly.
- **The first SUPER_ADMIN is created only by an artisan command** run by the operator
  (`umucyo:platform-admin:create`, password prompted, never in Git or chat). There is no
  seeder and no web sign-up.
- **Platform operations run without a tenant context**, and are audited as platform events.
  The full backup/restore itself stays an operator CLI/cron operation (P-007). B11 builds
  its UI/API.
- **Fallback:** if a second login is unwanted, **B1** is acceptable. **A is not
  recommended.**

---

## 2. Decision 2 – B3 database migrations

**Where these migrations run:** **only on the copies** during B3 (`umucyo_laravel_test`, then
`umucyo_dev`). They are additive Laravel migrations after the baseline
`0001_01_01_000000_adopt_existing_schema`. They match the legacy types (`int unsigned` ids,
InnoDB, `utf8mb4_unicode_ci`) and use FK `ON DELETE RESTRICT`. **The real DB gets them only
at the approved cutover**, with a fresh verified backup and a separate approval. Production
migrations need their own approval (CLAUDE.md §6).

**`down()` methods:** they never drop anything. They throw, the same as the baseline. A
rollback means leaving the new tables unused. The legacy app ignores them, so this is safe.

**After each migration on the copies:** regenerate `platform/database/schema/mariadb-schema.sql`
(the `DROP` statements are stripped automatically) and update the B2 meta-tests' expected
counts (32 → 34 tables, 76 → 81 FKs).

### M1 – `organization_user` (membership, P-006)

| Item | Proposal |
|---|---|
| Table/columns | `id int unsigned AI PK`; `organization_id int unsigned NOT NULL`; `user_id int unsigned NOT NULL`; `role_id int unsigned NOT NULL`; `status enum('active','suspended') NOT NULL DEFAULT 'active'`; `invited_by int unsigned NULL`; `joined_at datetime NULL`; `created_at`/`updated_at timestamp` |
| Constraints | FKs → `organizations.id`, `users.id`, `roles.id`, `users.id` (`invited_by`), all `RESTRICT` (4 FKs); `UNIQUE (organization_id, user_id)` |
| Indexes | `(user_id, status)` for "my organizations"; the unique key covers `(organization_id, …)` |
| Existing records affected | **None changed.** Rows are only added. `users.organization_id`/`role_id` stay as the legacy default organization and role (TENANCY §1) |
| Backfill | One idempotent statement: `INSERT INTO organization_user (organization_id, user_id, role_id, status, joined_at, created_at, updated_at) SELECT u.organization_id, u.id, u.role_id, 'active', u.created_at, NOW(), NOW() FROM users u LEFT JOIN organization_user m ON m.organization_id = u.organization_id AND m.user_id = u.id WHERE m.id IS NULL`. Account deactivation stays on `users.status`; membership `status` is per organization |
| Verification | `SELECT COUNT(*) FROM users` = `SELECT COUNT(*) FROM organization_user`; `SELECT COUNT(*) FROM users u LEFT JOIN organization_user m ON m.user_id=u.id AND m.organization_id=u.organization_id AND m.role_id=u.role_id WHERE m.id IS NULL` = 0; FK check `SELECT COUNT(*) … WHERE organization_id NOT IN (SELECT id FROM organizations)` = 0; the B2 suite and legacy suites still green; legacy login unchanged |
| Rollback | Leave the table unused (no legacy impact). On a copy: re-restore the copy from its dump |
| Backup | Before `umucyo_dev`: a fresh verified dump (SHA-256 + restore check), or reuse `C:\umucyo-backups\2026-12-04_b1_source_bar_management_db.sql` if `umucyo_dev` has no Laravel-written data. `umucyo_laravel_test`: no backup needed (rebuilt from the schema dump; tests roll back) |

**Coexistence risk:** the legacy app keeps creating users and changing roles without knowing
about `organization_user`. So:
- **during B3–B11**, memberships on the copies are kept in step by the idempotent
  reconciliation command `umucyo:reconcile-memberships` (the backfill above, plus a
  report of role differences, never deletions);
- **at the cutover**, the backfill runs on the real DB right before the switch, and user
  management moves to Laravel together with login (B11/cutover approval).

### M2 – `platform_admins` (SUPER_ADMIN storage, recommended B2)

| Item | Proposal |
|---|---|
| Table/columns | `id int unsigned AI PK`; `full_name varchar(120)`; `username varchar(50) UNIQUE`; `email varchar(120) UNIQUE`; `password_hash varchar(255)`; `status enum('active','disabled') DEFAULT 'active'`; `last_login_at datetime NULL`; `created_by int unsigned NULL` (self-FK → `platform_admins.id`); `disabled_at datetime NULL`; `created_at`/`updated_at timestamp` |
| Constraints | 1 self-FK `RESTRICT`; 2 unique keys. **No FK to organizations or users** (by design) |
| Indexes | the uniques; `status` |
| Existing records affected | None. **The table starts empty.** The first admin is created by the operator command after approval |
| Backfill | None |
| Verification | Table exists, empty; `users`/`roles` unchanged (column MD5 as in B2); a tenant session cannot reach `/api/v1/platform/*` (test); the `platform` guard rejects users-table credentials (test) |
| Rollback | Leave it unused; disable the `platform` routes |
| Backup | Same as M1 (one dump covers both) |

**If B1 is chosen instead**, the table becomes:
- `platform_admins(id, user_id int unsigned UNIQUE FK users, granted_by, granted_at, revoked_at, created_at, updated_at)`;
- an empty table, and the first grant is made by the operator command.

### M3 – `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`

**Not required for B3** if P-016 is accepted as recommended (§5). When they are needed
later, they are Laravel's standard tables:
- `sessions`: `id varchar PK`, `user_id int unsigned NULL` index (no FK), `ip_address`,
  `user_agent`, `payload longtext`, `last_activity int` index;
- `cache`/`cache_locks`: key PK, value, expiration;
- `jobs`/`job_batches`/`failed_jobs`.

Their impact on existing records is none; a rollback leaves them unused. Same backup rule.

---

## 3. Decision 3 – P-014 SQL mode

**Current implementation [V]:**
- `platform/config/database.php` sets `mariadb` `strict => false`, with explicit
  `modes = NO_ZERO_IN_DATE, NO_ZERO_DATE, NO_ENGINE_SUBSTITUTION`;
- this equals `@@GLOBAL.sql_mode` and the legacy app's effective mode;
- it is proven by `FoundationTest` (the session `sql_mode` equals the global value).

**Options:**
- **Keep the server's mode (current).**
- **Laravel default strict.** This adds `ONLY_FULL_GROUP_BY`, `STRICT_TRANS_TABLES` and
  `ERROR_FOR_DIVISION_BY_ZERO`.
- **Partial strict for Laravel only** (`STRICT_TRANS_TABLES`).

**Risks of changing now:**
- **One app strict and the other lenient** means the same input can succeed in one app and
  fail in the other, which breaks the parity tests (B4–B9).
- **`ONLY_FULL_GROUP_BY`** can reject ported legacy report queries (B9) that the reference
  fingerprint relies on.
- **The real gain is small:** strict writes protect against truncation and invalid enums,
  but Laravel already validates input (FormRequests, enum casts refuse unknown values, B2).
  No invalid enum values exist in the data [V B2].

**Recommendation [R]: keep the current setting.** Re-evaluate in the D-014 review after B9
(when every report query is ported). Then switch **both** apps together, with owner
approval.

**Proposed entry:**

> | P-014 | 2026-12-04 | **SQL mode of the Laravel connection:** until the D-014 strict-mode review is approved, the Laravel connection uses exactly the server's `sql_mode` (`strict => false`, explicit modes `NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION`). Strictness is enforced in application validation. Both apps switch to strict together after the review (planned after B9) | Owner, chat |

---

## 4. Decision 4 – P-015 testing conventions

These are already implemented in B1.1/B2 [V] and documented in `TESTING_STRATEGY.md` §2. The
decision records them formally.

**Proposed entry:**

> | P-015 | 2026-12-04 | **Test database conventions.**
> (1) Laravel tests run only on `umucyo_laravel_test`, loaded from the committed schema dump; `phpunit.xml` forces it and `TestCase` refuses any database not ending in `_test`.
> (2) Tests use `DatabaseTransactions` and their own fixtures/factories; `RefreshDatabase` is not used.
> (3) Destructive commands (`migrate:fresh/refresh/reset`, `db:wipe`) are prohibited everywhere; tests never run seeders.
> (4) Legacy suites run only on isolated `*_test` copies (e.g. `umucyo_live1011_test`) with `DB_DATABASE` set in the environment.
> (5) No test may connect to `bar_management_db` or the 10.4 fallback.
> (6) Test databases are created/reloaded only from verified dumps; dropping them needs approval.
> Supersedes `TESTING_STRATEGY.md`'s earlier `umucyo_test`/`RefreshDatabase` wording | Owner, chat |

---

## 5. Decision 5 – P-016 session / cache / queue drivers

| Question | Answer |
|---|---|
| Does Sanctum cookie auth (D-020) need database sessions? | **No.** Sanctum's stateful API uses the normal `web` session guard with **any** session driver. `file` is fully supported on one server |
| What would database sessions add? | Sessions that survive multiple app servers; listing and revoking a user's sessions ("log out other devices"). Neither is needed now. One server is planned (§15). The legacy-equivalent check "deactivated user is logged out" is done by B3 middleware **on every request**, which works with any driver |
| Database cache now? | **No.** Login throttling (`RateLimiter`) and the API limiter work with the `file` cache on one server (atomic locks supported). Database cache only matters with several servers |
| Database queue now? | **No.** There is no asynchronous work before exports (B9/B11: `GenerateExport`, `VerifyBackup`). `sync` is correct until then |
| Extra migrations if adopted | M3 tables (§2). On the real DB at cutover, every request would write `sessions.last_activity` to the business database |
| Operations/performance | File: no DB load, cleaned by PHP's session GC, but lost on a server move (users re-login; the offline queue survives, CLAUDE.md §10). Database: one write per request on the business DB, needs pruning; it allows session management features |

**Recommendation [R], safest sequence:**
1. **B3–B8:** keep `file` sessions, `file` cache and the `sync` queue. **No M3 migration in
   B3.** B3's migrations stay limited to M1 + M2.
2. **B9/B11** (first async export/backup verification): add `jobs`/`job_batches`/`failed_jobs`
   + the `database` queue, as one additive migration, with approval.
3. **Deployment preparation (before cutover):** decide `database` sessions/cache only if
   session management or more than one server is required. Otherwise keep `file`.
   `TARGET_ARCHITECTURE`'s "database drivers" then becomes "database queue; file
   sessions/cache on one server".

**Proposed entry:**

> | P-016 | 2026-12-04 | **Drivers:** `file` sessions, `file` cache and the `sync` queue through B8. The `database` queue (`jobs`, `job_batches`, `failed_jobs`, one additive approved migration) arrives with the first asynchronous work (B9/B11). `database` sessions/cache only if session management or several app servers are required (decided at deployment preparation). Sanctum cookie authentication works with any session driver. Refines `TARGET_ARCHITECTURE.md` | Owner, chat |

---

## 6. Proposed entries for Decisions 1 and 2

> | P-017 | 2026-12-04 | **SUPER_ADMIN model (D-010/D-020):** a dedicated `platform_admins` identity with its own credentials and Laravel guard `platform`, unrelated to organizations and to the `roles` table. Platform endpoints under `/api/v1/platform/*` with `auth:platform` and stricter throttling. Platform actions run without a tenant context and are audited as platform events (`audit_logs.organization_id` NULL). The first admin is created only by an operator artisan command; no seeder, no web sign-up. Full DB backup/restore stays an operator CLI/cron operation (P-007); organization owners keep per-organization export only. A flag on `users` and a SUPER_ADMIN row in `roles` are rejected | Owner, chat |
>
> | P-018 | 2026-12-04 | **B3 migrations (copies only):** additive Laravel migrations M1 `organization_user` (+ idempotent backfill from `users.organization_id`/`role_id`, reconciliation command during coexistence) and M2 `platform_admins` (empty), applied to `umucyo_laravel_test` and, after a verified backup, `umucyo_dev`. `down()` refuses; rollback = leave unused. `users`, `roles` and all business tables are unchanged. The real DB receives them only at the approved cutover with a fresh verified backup and separate approval | Owner, chat |

---

## 7. Approvals requested (owner)

| # | Decision | Recommendation |
|---|---|---|
| 1 | SUPER_ADMIN architecture | **B2: dedicated `platform_admins` + `platform` guard** (record P-017) |
| 2 | B3 migrations M1 + M2 on the copies, after a verified `umucyo_dev` backup | Approve (record P-018); M3 not in B3 |
| 3 | P-014 SQL mode | Keep the server mode (record as written) |
| 4 | P-015 testing conventions | Record as written |
| 5 | P-016 drivers | file/file/sync through B8; database queue at B9/B11 (record as written) |
| 6 | Start B3 implementation | After 1–5 |
| – | Separately pending | Push of `05d29fc`; clean-up of the 2 artifact `migrations` tables; MariaDB 10.11 as a Windows service |

---

## 8. B3 implementation checklist (to run after approval)

1. Record P-014…P-018 in `DECISIONS.md` (owner-approved wording).
2. Backup: verified dump of `umucyo_dev` (SHA-256 + restore check) in `C:\umucyo-backups\`.
3. Migrations M1, M2 (+ the reconciliation command). Apply to `umucyo_laravel_test`, then
   `umucyo_dev`. Run the verification queries (§2). Regenerate the schema dump and check
   that it has no `DROP`. Update the B2 meta-test counts.
4. Models `Membership` (`organization_user`) and `PlatformAdmin`; `User::memberships()`,
   `Organization::memberships()`.
5. Authentication for `/api/v1/auth/login|logout|me` with the Sanctum session cookie:
   - username **or** email (W1);
   - `password_verify`-compatible bcrypt;
   - **decide rehash-on-login:** Laravel defaults to 12 rounds vs legacy cost 10. The new
     hashes stay valid for legacy `password_verify`, but rehash writes to `users` (copies
     only until cutover). Recommendation: disable it until cutover;
   - session regeneration; logout POST only; generic errors; throttle 5/min per
     username + IP;
   - audit login, logout and failure (failure = platform event, organization NULL).
6. Middleware:
   - `EnsureActiveMembership` (active user, active membership, active organization;
     otherwise 403, and logout for a deactivated user);
   - `SetTenantContext` from the **session's** selected membership only;
   - organization switch endpoint (an active membership only; regenerate the session).
7. Gates and Policies: role matrix for owner/manager/cashier/stock_manager per membership,
   plus the ownership checks (same organization) per model. Child models are checked
   through the parent.
8. Platform guard: `platform` provider/guard, `/api/v1/platform/me`, and the operator
   command `umucyo:platform-admin:create`. No organization data endpoints yet (B11).
9. Tests:
   - login with real legacy hashes;
   - session regeneration;
   - CSRF on POST (the first real check, B1.1 gap);
   - throttling;
   - inactive user / suspended membership / suspended organization → 403;
   - role matrix;
   - cross-tenant access (organization A cannot see or switch to B);
   - a tenant session cannot reach the platform API, and vice versa;
   - membership backfill counts;
   - legacy suites unchanged (login 15/15, reference 92/92).
10. Docs:
    - B3 report;
    - `TENANCY_ARCHITECTURE`/`SECURITY_ARCHITECTURE` status;
    - `DATABASE_ADOPTION_PLAN` (new tables);
    - `PROJECT_STATUS` checklist.

    Then stop for review and commit approval.
