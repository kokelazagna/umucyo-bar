# B11 – Admin and platform API: implementation report

**Date:** 2026-12-07 · **Branch:** `phase-4-b1-laravel-foundation` (on top of `e2c4420`)
· **Status:** built and tested on the copies, **accepted by the owner on 2026-12-07** ("Accept B11",
D-046, including Z1–Z4). Nothing committed or pushed.

Design: `docs/reports/B11_ADMIN_PLATFORM_DESIGN_PROPOSAL.md`, approved 2026-12-07 ("Approve as
recommended", D-044, P-052…P-058). Labels: **[V]** verified by a run on 2026-12-07, **[R]** read
from code.

## 1. Summary

- **Legacy fixes K1–K3 (P-054)**, with the regression test `tests/legacy_admin_fixes_test.php`:
  **22 / 22** pass. On a copy of the `HEAD` code, **14** of the 22 checks fail [V]. They are to be
  committed on their own, before B11.
  - **K1 (closes C5):** `backup/download` exports **only the session organization**. The download
    is a ZIP of CSVs built with the existing `zip_build` from `xlsx_helper.php`, so no new PHP
    extension is needed. Child tables are filtered through their parent's organization, and
    `users.password_hash` and `remember_token` are left out. `backup/restore` now answers "Restoring
    a database is a platform operation. Contact the platform administrator.", and the restore form
    is gone. The page is called "Data export" and shows the organization's row counts only. Files:
    `backup_controller.php`, `backup_service.php`, `backup_model.php`, `app/Views/backup/index.php`,
    `app/Views/partials/sidebar.php` (label). `tests/cross_tenant_test.php` now reports **42 passed,
    0 known, 0 new** [V].
  - **K2 (U1):** an invalid status is refused with "Choose a valid status."
    (`user_validator.php`).
  - **K3 (U2):** user update and user toggle each run in one transaction. The organization's active
    owners are read with a locking `SELECT … FOR UPDATE`, the target user is re-read with a lock,
    and the last-owner count uses the rows the locking read returned (see Z1). Files:
    `user_controller.php` and the protected `app/Models/user_model.php` (approved under P-054: new
    `lock_active_owners`, `other_active_owners`, and `find_user(..., $lock)`; `count_active_owners`
    is kept but no longer used). The two-process race test keeps an owner in **20 of 20** rounds.
    On `HEAD`, every owner was lost in 3 of 20 rounds [V].
- **Tenant API** under `/api/v1`, inside `auth:sanctum` + `tenant`:

  | Ability (owner only) | Endpoints |
  |---|---|
  | `users.manage` | `GET /roles`, `GET/POST /users`, `GET/PUT /users/{id}`, `POST /users/{id}/toggle` |
  | `audit.view` (new) | `GET /audit-logs` (filters `action`, `user`, `from`, `to`; 50 per page, at most 200), `GET /audit-logs/actions` |
  | `organization.manage` (new) | `GET /organization`, `PUT /organization` (the name only, P-057) |
  | `organization.export` | `GET /organization/export` (ZIP of CSVs, P-053) |

- **Platform API** (`auth:platform` + `platform.active`, rate limit 30 per minute per platform
  administrator): `GET/POST /platform/organizations` (create = the organization plus its first
  owner, P-056), `GET /platform/organizations/{id}`, `POST …/suspend`, `POST …/activate`,
  `GET /platform/audit-logs` (platform events only).
- **Parity with the real legacy controllers [V]:** 22 steps (create, update, toggle, refusals),
  7 users, 14 audit rows, and 7 audit searches with 14/2/4/14/14/0/1 hits. The legacy run gives
  the same result on PHP 8.2 and PHP 8.4.
- **Export benchmark [V]:** 550,010 rows in 31 tables in **26.1 s**, with a 6.0 MB memory peak and a
  3.7 MB file. Targets were at most 60 s and 256 MB.
- **No schema change, no index, no migration.** Invitations are postponed (P-055).

## 2. Files

### Legacy (separate commit, K1–K3)

| File | Change |
|---|---|
| `app/Models/backup_model.php` | Allow-list of tables with their organization scope (direct, own row, lookup, through parent), hidden columns, scoped reads with explicit columns ordered by id |
| `app/Services/backup_service.php` | `build_organization_export()` (ZIP of CSVs with BOM), restore refusal constant |
| `app/Controllers/backup_controller.php` | Download = organization export with the `backup_download` audit row. Restore refused |
| `app/Views/backup/index.php`, `app/Views/partials/sidebar.php` | "Download your data" panel, platform-operation notice, label "Data export" |
| `app/validators/user_validator.php` | K2 |
| `app/Controllers/user_controller.php`, `app/Models/user_model.php` (protected, approved) | K3 |
| `tests/legacy_admin_fixes_test.php` (new) | 22 checks, including the 20-round two-process owner race |

### Laravel (`platform/`)

| File | Role |
|---|---|
| `app/Support/Auth/Abilities.php` | `audit.view`, `organization.manage` (owner only) |
| `app/Support/Admin/UserRules.php` | Port of `validate_user` with K2 |
| `app/Support/Admin/Members.php` | Membership reads and writes (§5.2 of the proposal), owner locks, uniqueness |
| `app/Support/Admin/OrganizationExport.php` | ZIP of CSVs with temporary files and a README |
| `app/Actions/Admin/SaveUser.php`, `ToggleUser.php` | Create, update, toggle, with the locked last-owner check and the legacy audit rows |
| `app/Http/Controllers/Admin/{UserController,AuditLogController,OrganizationController}.php` | Tenant endpoints |
| `app/Http/Controllers/Platform/OrganizationAdminController.php` | Platform endpoints |
| `app/Providers/AppServiceProvider.php` | `platform` rate limiter |
| `routes/api.php` | The routes of §1 |
| `tests/Feature/Admin/*` (8 test files, 1 fixtures trait), `tests/Concurrency/admin_worker.php` | §3 |

### Parity reference

`tests/parity/admin_scenario.json`, `tests/parity/admin_snapshot.php`,
`tests/legacy_admin_reference.php` → `tests/reference/legacy_admin_fingerprint.json`.

## 3. Test results (2026-12-07) [V]

### Laravel (`umucyo_laravel_test`)

| Test | Result |
|---|---|
| `AdminParityTest` (fingerprint vs. Laravel) | passed (56 assertions) |
| `UsersApiTest` | 6 passed |
| `AuditAndOrganizationTest` | 3 passed |
| `AdminRolesTest` (only owners reach the administration; guests, suspended members, CSRF) | 2 passed |
| `AdminTenancyTest` (users, audit rows and the name of another organization are out of reach) | 1 passed |
| `PlatformApiTest` (list, create, suspend, activate, platform audit, the two APIs kept apart) | 3 passed |
| `tests/Feature/Admin` together | **16 passed, 2 skipped (on demand), 492 assertions** |
| `AdminConcurrencyTest` (`RUN_CONCURRENCY=1`; two owners deactivate each other) | passed: 3 rounds, each with 1 accepted and 1 refused |
| `OrganizationExportBenchmarkTest` (`RUN_BENCHMARK=1`) | passed: 550,010 rows, 26.09 s, 6.0 MB peak |
| Full suite | **206 passed, 7 skipped (on demand), 25,061 assertions**, 608 s (B10: 190 passed / 5 skipped) |

### Legacy (`umucyo_live1011_test`, PHP 8.2)

| Test | Result |
|---|---|
| `scripts/lint.php` | no new errors. The only error is `tests/_test_head3.php`, a tracked S0 leftover already documented since the system audit |
| `scripts/verify-case-sensitive-paths.php` | passed |
| `tests/cross_tenant_test.php` | **42 passed, 0 known, 0 new** (B10: 41 + 1 known, C5) |
| `tests/legacy_reference_test.php` | 92 / 92 |
| `tests/console_login_test.php` | 15 / 15 |
| `tests/acceptance.php` | 31 / 31 |
| `tests/render.php` | all screens clean (including the new export page) |
| `legacy_tables_fixes_test` / `legacy_reports_fixes_test` / `legacy_sync_fixes_test` / `legacy_admin_fixes_test` | 20 / 31 / 28 / 22, all passed |
| `legacy_reports_dashboard_reference`, `legacy_sync_reference`, `legacy_admin_reference` | rerun. The fingerprints are identical apart from the `generated` and `php` fields, so the committed files were put back |

The protected files are unchanged apart from the approved `app/Models/user_model.php`
(22 lines added, 2 removed).

## 4. Differences from the proposal (for acceptance)

| # | Difference | Why |
|---|---|---|
| **Z1** | The last-owner check counts the owners **returned by the locking read** and re-reads the target with a lock, instead of locking and then counting with a second plain `SELECT` | The Laravel concurrency test found a real race in the first version. In REPEATABLE READ, a plain `SELECT` after `FOR UPDATE` reads the transaction's old snapshot, so two owners could still deactivate each other. The fix is in both Laravel and legacy (K3) |
| **Z2** | Child tables are exported by paging their parents' ids (1,000 parents at a time, then `child WHERE parent_id IN (…)`), not with key-set chunks over a subquery | The first version took 301 s on the benchmark data. This one takes 26 s |
| **Z3** | The ZIP is named `bssbms_export_{slug}_{YmdHis}.zip` in both apps, not `organization-{slug}-…` | One name for the same export in legacy and Laravel |
| **Z4** | The users file holds the organization's members (through `organization_user`), with the membership role and status. A user's API record has `status` (the membership) and `account_status` (`users.status`) | §5 of the proposal: for a member from another home organization, the account fields belong to that organization |

## 5. Findings

| # | Finding | Proposal |
|---|---|---|
| A1 | The legacy race was real and is reproducible on `HEAD` (3 of 20 rounds lose every owner) | Fixed by K3 |
| A2 | `count_active_owners()` in `user_model.php` is no longer called | Keep it for now (protected file). Remove it in a later approved clean-up |
| A3 | Changing the organization name does not change its slug, so export file names keep the old slug | Accepted. A slug change would be a platform operation |

## 6. Not included

Commits, push, merge, PR, deployment, B12, frontend, invitations, organization settings beyond
the name, a web restore, any schema change.
