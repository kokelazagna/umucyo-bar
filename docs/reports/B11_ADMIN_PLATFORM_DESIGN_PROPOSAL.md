# B11 – Admin and platform: design proposal

**Date:** 2026-12-07 · **Branch:** `phase-4-b1-laravel-foundation` (on top of `e2c4420`)
· **Status:** proposal, **waiting for owner approval**. Nothing has been built and no file
outside this report, `DECISIONS.md` and `PROJECT_STATUS.md` was changed.

Labels: **[V]** verified on 2026-12-07 (a run or a read-only query), **[R]** read from code,
**[P]** proposed.

## 1. What B11 is

B11 is the last module of the Laravel backend (B2–B12 execution map §3): **users, the audit
viewer, organization settings, the per-organization export and the SUPER_ADMIN platform
operations**, and it closes the audit finding **C5** (whole-database backup and restore by any
organization owner). The rest of the legacy settings screen is already ported: areas and
tables in B8, unit conversions in B4.

The same limits as B4–B10 apply:
- no frontend;
- Laravel stays non-user-facing, and the legacy app stays the only production writer;
- copies only;
- no schema change unless you approve it separately (§10).

## 2. Legacy behaviour [R]

### 2.1 Users (`app/Controllers/user_controller.php`, owner only: `require_role([])`)

| Action | Behaviour |
|---|---|
| `user/index` | Users of the organization, paged, newest first (`get_users_page`) |
| `user/store`, `user/update` | `validate_user` rules:<br>• full name 2–120 characters<br>• username `^[A-Za-z0-9._-]{3,50}$`<br>• e-mail valid and at most 120 characters<br>• phone `^[0-9+\s-]{7,20}$`<br>• a known role<br>• password of at least 8 characters with a letter and a digit, entered twice; required on create, optional on edit (empty keeps the old one)<br>Username and e-mail are **globally** unique (D-013, P-009) |
| self-edit | You cannot change your own role or status |
| last owner | "There must always be at least one active owner." (on update), "You cannot deactivate the last active owner." (on toggle) |
| `user/toggle` | active ↔ inactive; you cannot deactivate your own account |
| Audit rows | • `user_create` (`username (role)`)<br>• `role_change` (`username: old -> new`)<br>• `password_reset`<br>• `user_update`<br>• `user_active` / `user_inactive` |

### 2.2 Audit viewer (`user/audit`, owner only)

- Filters: action, user, from, to.
- Rows of the session organization only, newest first, joined to the user's name.
- The action filter lists the distinct actions of the organization.
- **No paging:** the query has no `LIMIT` and the view prints every row (`audit_model.php:13-44`).

### 2.3 Backup and restore (`app/Controllers/backup_controller.php`, owner only)

- **Download:** a `.sql` file with `DROP TABLE`, `CREATE TABLE` and `INSERT` statements for
  **every table of the database**. It includes every organization and every user's
  `password_hash`.
- **Restore:** upload a `.sql` file of at most 50 MB and type `RESTORE`.
  - The file is checked line by line, and a safety copy goes to `storage/backups/`.
  - Then it **replaces the data of every organization**.
  - The owner is signed out afterwards.

This is C5. `tests/cross_tenant_test.php:270` fails on it by design.

### 2.4 Platform

- The legacy app has no platform administrator.
- Laravel B3 has the `platform_admins` identity, the `platform` guard, and
  `/api/v1/platform/auth/{login,logout}` plus `/platform/me` (P-017).
- No platform operation exists yet.

### 2.5 Data (real `bar_management_db`, read-only) [V]

| Fact | Value |
|---|---|
| Organizations | 2: id 1 (4 users, 308 audit rows) and id 2 (0 users, 0 rows; the P-008 / D-011 test organization) |
| `organizations` columns | `id`, `name`, `slug` (unique), `status`, `created_at` only |
| Audit rows | 311 (3 `login_failed` platform rows with `organization_id` NULL) |
| `backup_download` / `backup_restore` audit rows | **0**: the legacy backup has never been used on the real database |
| Tables without `organization_id` | `bar_tables`, `payments`, `product_price_history`, `product_units`, `purchase_items`, `sale_items` (each reached through its parent), plus `organizations`, `roles` and `schema_migrations` |

## 3. Findings

| # | Finding | Evidence | Proposal |
|---|---|---|---|
| **C5** | Any organization owner can download every organization's data and password hashes, and can replace every organization's data by a restore | [R] §2.3; [V] `cross_tenant_test` 41 + 1 | Legacy fix K1 (§8). In Laravel: a per-organization export only, and no web restore (D-010, P-007) |
| U1 | An invalid `status` in the user form is not refused. `validate_user` resets a **local copy** of `$d`, so the bad value reaches `UPDATE users SET status = ?`. In the current non-strict SQL mode an unknown enum value is stored as `''`, which locks the user out | [R] `user_validator.php:24-26` | Legacy fix K2. Laravel refuses with 422 |
| U2 | The last-owner check is not locked. Two owners who deactivate or demote each other at the same moment can leave no active owner | [R] `count_active_owners` then `set_user_status`, no transaction | Legacy fix K3 (one transaction, owner rows `FOR UPDATE`). Laravel does the same |
| U3 | The audit viewer loads every row | [R] §2.2 | Laravel pages it (50 per page, at most 200). Legacy is kept as it is |
| U4 | During the coexistence, roles live in two places: `users.role_id`/`status` (read by the legacy app) and `organization_user` (read by Laravel). Today every user has one membership, in their home organization (B3 backfill) | [R] `ReconcileMemberships` | §5.2: for the home organization, Laravel writes both in one transaction. No other dual write |
| U5 | `organizations` has no settings columns (no currency, time zone, address or logo) | [V] §2.5 | Organization settings in B11 = the name only. More fields need a schema change (Q6) |

## 4. Proposed Laravel API [P]

All endpoints are JSON under `/api/v1`, with the B3–B10 conventions:
- tenant only from the session membership;
- 401 for guests, 403 for a suspended member or a missing ability, 419 for CSRF;
- 404 for another organization's ids;
- 422 with the legacy messages.

### 4.1 Organization (inside `auth:sanctum` + `tenant`)

| Method and path | Ability | Notes |
|---|---|---|
| `GET /roles` | `users.manage` | id, name |
| `GET /users` | `users.manage` | Members of the session organization, paged (legacy order `created_at DESC, id DESC`), with role and status of the membership and `last_login_at`. Never `password_hash` |
| `GET /users/{id}` | `users.manage` | 404 unless the user is a member of the session organization |
| `POST /users` | `users.manage` | Legacy rules and messages (§2.1). Creates the `users` row (home organization = session organization) and its active membership in one transaction. Audit `user_create` |
| `PUT /users/{id}` | `users.manage` | Legacy rules, including self-edit, the last owner (locked) and an optional password. Audit `role_change`, `password_reset` and `user_update` as legacy |
| `POST /users/{id}/toggle` | `users.manage` | Legacy rules. Audit `user_active` / `user_inactive` |
| `GET /audit-logs` | `audit.view` | Filters `action`, `user`, `from`, `to` (legacy date rules), paged, `id DESC`, with the user's name. Rows of the session organization only |
| `GET /audit-logs/actions` | `audit.view` | Distinct actions of the organization |
| `GET /organization` | `organization.manage` | id, name, slug, status, created_at, member count |
| `PUT /organization` | `organization.manage` | Name only (2–150 characters). Audit `organization_update` (`old -> new`) |
| `GET /organization/export` | `organization.export` | §6. Audit `organization_export` |

New abilities, owner only, like legacy `user/audit` and `user/*`:
- `audit.view` => `[]`
- `organization.manage` => `[]`

`users.manage` and `organization.export` already exist (`Abilities.php`). Nobody gains or loses
access compared with legacy.

### 4.2 Platform (SUPER_ADMIN, `auth:platform` + `platform.active`, no tenant context, P-017)

| Method and path | Notes |
|---|---|
| `GET /platform/organizations` | All organizations with status, member count and created_at (no business figures) |
| `GET /platform/organizations/{id}` | One organization and its owners (names and usernames only) |
| `POST /platform/organizations/{id}/suspend`, `/activate` | Changes `organizations.status`. Members of a suspended organization get 403 on their next request (B3 middleware, legacy `require_active_organization`). Audit row `organization_suspend` / `organization_activate` with `organization_id` = that organization, `user_id` NULL, details naming the platform admin |
| `POST /platform/organizations` | **Q5:** create an organization and its first owner (name, slug, owner's full name, username, e-mail, password; legacy user rules). One transaction: `organizations`, `users`, `organization_user`. Audit `organization_create` |
| `GET /platform/audit-logs` | Platform events only (`organization_id` NULL, such as `login_failed`), paged |

- **Not in the web API:** full database backup and restore. They stay operator CLI and cron
  operations (`mysqldump`, encrypted, off-server) as in `docs/operations/DEPLOYMENT_PLAN.md`
  (D-010, P-007, P-017). B11 adds no restore endpoint and no restore command.
- Platform endpoints get the stricter platform throttle (P-017).

## 5. Users across organizations [P]

### 5.1 What an owner may change

| Field | Who may change it |
|---|---|
| Membership role and status in the session organization | The owner of that organization |
| Account fields (full name, username, e-mail, phone, password) | The owner of the user's **home** organization (`users.organization_id`) only. Otherwise 403: "This account is managed by its own organization." This stops an owner of organization B from taking over an account that also belongs to organization A. Today every user has one membership, so nothing changes in practice |

### 5.2 Coexistence with the legacy app (U4)

| Change | Rows written, in one transaction |
|---|---|
| Role or status change in the home organization | `organization_user.role_id`/`status` **and** `users.role_id`/`status`, because the legacy app reads `users` |
| Laravel `inactive` | membership `suspended`. The enum values differ: `users.status` is active/inactive, `organization_user.status` is active/suspended |
| Change in any other organization | The membership only. The legacy app never sees such memberships |
| Create | `users` and the membership together, as the B3 backfill would |

`umucyo:reconcile-memberships` stays the safety net for changes made in the legacy app.

### 5.3 Other rules

- **Invitations:** not in B11 (Q4). An invitation needs a new table (token, expiry, e-mail)
  and outgoing mail, and neither exists. Until then a person who works for two organizations
  gets a second username, as in legacy. Attaching an existing account by typing its username
  is **not** proposed, because it would reveal accounts and adds people without their consent.
- **Passwords** are stored with `password_hash(…, PASSWORD_BCRYPT)` exactly as legacy, so both
  apps can verify them (P-016 rehash stays off).

## 6. Per-organization export (P-007) [P]

| Aspect | Proposal |
|---|---|
| Format | One ZIP (`organization-{slug}-{YYYYmmdd-His}.zip`) with one CSV per table (UTF-8 with BOM, the B9 `CsvWriter`) and a `README.txt` that lists the tables, row counts, the export time and who exported |
| Built how | Written to a temporary file with `ZipArchive` in key-set chunks of 1,000 rows (the B9 XLSX pattern), sent, then deleted |
| Tables | Every tenant table filtered by `organization_id`. The six child tables come through their parent's organization (`sale_items` and `payments` via `sales`, `purchase_items` via `purchases`, `product_units` and `product_price_history` via `products`, `bar_tables` via `bar_areas`). Plus the session organization's own `organizations` row and its `organization_user` rows |
| Never exported | `users.password_hash` and `remember_token`; other organizations; `platform_admins`; `schema_migrations`; Laravel session files |
| Users file | Only members of the organization: id, full name, username, e-mail, phone, role, membership status, last login |
| Read-only | The only write is the `organization_export` audit row |
| Size check | On-demand benchmark on the B9 benchmark data (one year, 110,000 sales). Targets: at most 60 s and at most 256 MB of memory. If they are missed, I come back with a queued-job design, which needs the P-016 `jobs` migration and its own approval |
| Restore or import | Not in B11 (P-007: a future feature with its own design) |

## 7. Deliberate differences (Laravel only) [P]

| # | Difference | Why |
|---|---|---|
| V1 | Audit viewer paged (50, at most 200) | U3 |
| V2 | The last-owner check runs in one transaction with the owner rows locked | U2 |
| V3 | Invalid `status`, unknown role or a role from another table: 422 | U1 |
| V4 | Account fields only from the home organization (§5.1) | Multi-organization safety |
| V5 | The backup is replaced by the per-organization ZIP of CSVs. No restore | C5, D-010 |
| V6 | Organization name editable by the owner (legacy has no screen) | P-012 "organization settings" |
| V7 | Platform organization list, suspend, activate (and create, if Q5 is yes) | P-017, D-010 |

## 8. Legacy fixes (Q3) [P]

As for F1, T1–T7 and Y1–Y3: a separate small task and commit **before** the B11 code, with the
regression test `tests/legacy_admin_fixes_test.php`.

| Fix | Change | Files |
|---|---|---|
| **K1** (C5) | `backup/download` exports **only the session organization**. It becomes the same ZIP of CSVs as §6, built with the ZIP writer already in `xlsx_helper.php`, which needs no PHP extension. `get_all_table_rows()` keeps its name but filters every table by the session organization, directly or through the parent (§6), and password hashes are left out. **`backup/restore` is removed from the web app**: the action answers "Restoring a database is a platform operation. Contact the platform administrator." and the restore form is removed from `app/Views/backup/index.php`. The page's table list shows only the organization's row counts. `tests/cross_tenant_test.php` then reaches 42 / 42 | `backup_controller.php`, `backup_service.php`, `backup_model.php`, `app/Views/backup/index.php` |
| **K2** (U1) | An invalid status is refused: "Choose a valid status." | `user_validator.php` |
| **K3** (U2) | User update and toggle run in one transaction, with the organization's active owner rows locked `FOR UPDATE` before the last-owner count | `user_controller.php`, `user_model.php` (**protected file**: needs your approval as part of Q3) |

- K1 removes a feature that has never been used on the real database (0 `backup_*` audit rows,
  §2.5).
- A full backup stays available to the operator through `mysqldump` (the procedure in
  `DEPLOYMENT_PLAN.md`).
- **Alternative to K1:** leave the legacy backup as it is until the cutover and close C5 in
  Laravel only. The cross-tenant test would keep its 1 known failure, and every owner keeps
  full-database access as long as the legacy app is in use.

## 9. Parity and tests [P]

**Parity:** `tests/legacy_admin_reference.php` (new) replays a scenario through the real legacy
controller actions with `tests/parity/legacy_action_runner.php`, as in B4. The scenario covers:
- create, update and toggle, with every validation message;
- self-edit, the last owner, a duplicate username and e-mail, a password change;
- audit searches with every filter (after K1–K3).

`AdminParityTest` replays it through the API. It compares the messages, the `users` rows
(without hashes), whether each password verifies, the audit rows, and the audit search results
(all pages put together).

**Laravel tests**

| Test | Covers |
|---|---|
| `UsersApiTest` | Rules and messages; self-edit; last owner; password optional on edit; both-table writes in the home organization (§5.2); audit rows |
| `AuditViewerTest` | Filters, date rules, paging, distinct actions; platform rows never shown to an organization |
| `OrganizationApiTest` | Show and rename, audit row |
| `OrganizationExportTest` | Every table present; row counts equal the organization's rows; no other organization's row and no password hash in any file (a second organization with known rows, searched in every file); the audit row; the temporary file is deleted |
| `AdminRolesTest` | 4 roles × every endpoint; guest 401, suspended 403, CSRF 419 |
| `AdminTenancyTest` | Another organization's users, audit rows and export are out of reach; account fields of a user from another home organization give 403 |
| `PlatformApiTest` | Organization list and show, suspend (the members get 403 on their next request) and activate, create (Q5), platform audit; an organization user gets 401 on platform routes and a platform admin gets 401 on tenant routes |
| `AdminConcurrencyTest` | On demand: two owners demoting each other at once leave one active owner |
| `OrganizationExportBenchmarkTest` | On demand: §6 targets |

**Not in B11:** browser tests (no frontend).

## 10. Database

- **No schema change in the recommended scope.**
- B11 writes only to `users`, `organization_user`, `organizations` (name and status) and
  `audit_logs` on the copies.
- These would each need a separate schema approval and backup:
  - invitations (Q4);
  - organization settings columns (Q6);
  - the `jobs` table for a queued export (§6, only if the benchmark fails).

## 11. Questions for the owner

| # | Question | Recommendation |
|---|---|---|
| Q1 | Approve the organization endpoints of §4.1, the new owner-only abilities `audit.view` and `organization.manage`, and the multi-organization rules of §5 (account fields from the home organization; both-table writes in the home organization) | Yes |
| Q2 | Approve the per-organization export of §6 (ZIP of CSVs, synchronous, benchmark targets) and no restore in Laravel | Yes |
| Q3 | Legacy fixes K1 (per-organization backup download, web restore removed; closes C5), K2 and K3, including the change to the protected `app/Models/user_model.php` for K3, as a separate task and commit before B11 | Yes, all three |
| Q4 | Invitations: postpone them (new table and mail) | Postpone |
| Q5 | Platform: organizations list, show, suspend and activate, and also **create an organization with its first owner** | Yes, including create (needed to onboard a second real organization without SQL) |
| Q6 | Organization settings: the name only in B11. Currency, time zone, address and logo later, with a schema change | Name only |
| Q7 | Approve the differences V1–V7 and the parity and test plan of §9 (new fingerprint `tests/reference/legacy_admin_fingerprint.json`) | Yes |

## 12. After B11

**B12 (backend acceptance):**
- OpenAPI documentation of every `/api/v1` endpoint;
- a security review, including S9 (API rate limit and offline queues) from B10;
- a full parity run of B4–B11 on PHP 8.2 and 8.4;
- the open items list (migration 004 global uniques, strict SQL mode review, test data P-008).

Then you accept the backend, before any frontend work (D-019).
