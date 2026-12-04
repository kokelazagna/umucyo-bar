# Project Checkpoint – 2026-12-04

Re-verified from scratch: earlier reports were not trusted without checking.
Labels: **[V]** verified by a command today · **[R]** from earlier reports, not re-run today.
No secrets are shown; `.env` was inspected by key names only.

## 1. Verified current state

**Git [V]**

| Item | Value |
|---|---|
| Branch | `phase-3-s1-tenant-correctness` |
| Latest commit | `8ada056` (2026-12-04) "B0: tenant constraints (migration 003), MariaDB 10.11 move, legacy reference tests" |
| Previous | `8e816e3` S0+S1 · `5bdf5ce` protected-file fixes |
| Remote | `origin/phase-3-s1-tenant-correctness` = `8ada056` (in sync) |
| `master` / `origin/master` | `5bdf5ce`, untouched. No merge, no PR |
| Staged / unstaged / untracked at the start of the check | 0 / 0 / 0 |
| Protected files | unchanged by the B0 commit. Their last change is S1 (`8e816e3`, D-018) |
| `platform/` | does not exist. Laravel is **not installed** |

**Correction to the resume brief:** the brief says B0 "has not yet been committed or
pushed". That was true in the last report (2026-11-28), but **B0 was committed and pushed
on 2026-12-04** after the owner's explicit "Approve commit + push". The 14 files in the
commit are exactly those in `B0_FINAL_PRECOMMIT_REVIEW.md` §2, with hashes re-checked
before staging. The applied migration 003 is stored byte-identical
(`662c73fc5271`, LF by `.gitattributes`), so the runner's checksum check holds on any
checkout.

**Database and application [V]**

| Check | Result |
|---|---|
| `.env` | keys `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` only; 0 other keys; git-ignored; web request → HTTP 403 |
| App connection (`connection.php`, PHP 8.2.12 and 8.4.28) | `10.11.19-MariaDB`, port 3307, `bar_management_db` |
| Legacy app (port 80) | login page HTTP 200 |
| Migrations | 001, 002, 003 recorded; 003 checksum `662c73fc5271` = committed file |
| Schema | 76 FKs; 22 `organization_id` FKs; only `audit_logs.organization_id` nullable |
| Data (counts only) | 2 organizations, 4 users, 310 audit rows, 0 sales; latest audit entry 2026-11-27 15:12 |
| MariaDB 10.4 fallback (3306) | `10.4.32`, read only: last table update 2026-11-27 22:44:39 (before the switch); 310 audit rows. Untouched |
| Isolated test DBs on 3307 | `umucyo_live1011_test`, `umucyo_m1011_test` (plus the default empty `test`) |

**MariaDB 10.11 was down again today**, as on 2026-11-28 (it is not a Windows service;
no `mysql-xamp84` service exists). On the owner's approval it was started at 10:57 with
its own config, cleanly. No real use of the app on 10.11 has been recorded since the
switch: the latest audit row predates it. The 10.4 fallback therefore still holds the
same business data.

## 2. Completed work

| Stage | Status | Evidence |
|---|---|---|
| Configuration, design system (approved), audit, Phase 2 blueprint | done | `docs/architecture/`, `docs/design/`, D-003, D-007, D-009 |
| S0 safety, S1 tenant correctness | done, committed `8e816e3` | D-015…D-018, `docs/migration/S1_TENANT_CORRECTNESS.md` |
| B0.1–B0.5 prerequisites | done | `docs/reports/B0_PREREQUISITES_REPORT.md` |
| Migration 003 on the real DB | done (D-023) | B0 report §9 |
| Move to MariaDB 10.11 | done (D-024) | B0 report §10 |
| B0 reconciliation + pre-commit review | **complete** | `docs/reports/B0_FINAL_PRECOMMIT_REVIEW.md` |
| B0 commit + push | **done**, `8ada056` | this report §1 |

Last test results [R] (2026-11-28, isolated `umucyo_live1011_test`, PHP 8.2 and 8.4):

| Suite | Result |
|---|---|
| Reference test | 92/92 |
| Cross-tenant | 36/37 (known C5) |
| Acceptance | 31/31 |
| Login | 15/15 |
| Render | 8/8 |
| Path check | passed |
| Lint | 126 OK, 1 pre-existing error in `tests/_test_head3.php` |
| `other_feature_test.php` and the Playwright suite | not run (stale) |

No code changed since then, so they were **not re-run today**.

## 3. Changed and untracked files (now)

After this checkpoint, the working tree holds two uncommitted documentation changes:

| File | State | Why |
|---|---|---|
| `PROJECT_STATUS.md` | modified | records `8ada056`, B0 closed, next step B1 (approved by the owner: "note the commit") |
| `docs/reports/PROJECT_CHECKPOINT_2026-12-04.md` | new | this report |

Nothing is staged. Committing these needs approval.

## 4. Outstanding work

1. **B1 Foundation** (not started; needs approval): Laravel 13 in `platform/`, PHP 8.4,
   Sanctum, baseline that adopts the existing schema, PHPUnit on a separate test DB.
2. B2–B12 backend (models, identity and tenancy with `organization_user` and SUPER_ADMIN,
   master data, purchasing/stock, POS/sales, tables, cash, debts/expenses, reports,
   offline sync `/api/v1`, audit, backend acceptance). Then owner acceptance, and only
   then frontend F0–F8 (D-019).
3. Smaller open items:
   - `*_test` guards for `acceptance.php`, `render.php`, `console_login_test.php`;
   - off-machine encrypted backups;
   - C5 SUPER_ADMIN backup/restore design;
   - migration 004 (drop global unique keys);
   - D-011 test-data classification;
   - S3 test clean-up (lint error, stale `other_feature_test`, Playwright `BASE`);
   - N9 `dev_router.php`;
   - optionally register MariaDB 10.11 as a Windows service.
4. Documentation drift:
   - **CLAUDE.md §5** still names `phase-3-saas-modernization` as the current branch; the
     actual one is `phase-3-s1-tenant-correctness`;
   - **D-022** does not yet record that B0 was pushed on approval;
   - the roadmap's B2 row says "62 FKs" (now 76).

   Each correction needs owner approval.

## 5. Remaining risks

1. **The app goes down after every reboot** until 10.11 runs as a service. This happened
   twice.
2. **Unguarded tests + `.env` → real DB.** Running them without `DB_DATABASE=*_test` would
   write to the real DB.
3. **Backups only on this laptop** (`C:\umucyo-backups`).
4. **The fallback gets stale** once real business data is written on 10.11 (none so far).
5. **Web exposure of `platform/` once installed.** The root Apache serves the whole repo
   folder, so `platform/` (including `vendor/`, `storage/` and `platform/.env`) needs its
   own `Require all denied` before anything is installed (see §6).
6. **Laravel on a shared database:** the Laravel `migrations` table and any Laravel tables
   (sessions, cache, jobs, `personal_access_tokens`, `organization_user`) are schema
   changes. They must never reach `bar_management_db` without a separate approval.
7. Local root with an empty password (D-016, dev only).

## 6. Exact next action requiring approval – B1 Foundation (proposal)

Each step is listed for approval. **Nothing below has been done.**

1. New branch `phase-4-b1-laravel-foundation` from `8ada056`. Optionally commit this
   checkpoint first.
2. Add a new (unprotected) `platform/.htaccess` with `Require all denied` **before**
   installing, then confirm with HTTP requests that `platform/.env` and `platform/vendor`
   answer 403.
3. Install: `C:\composer\composer84.cmd create-project laravel/laravel:^13.0 platform`,
   then Sanctum (`php artisan install:api`). This downloads packages from Packagist, and
   **needs the install approval (CLAUDE.md §17)**.
4. Laravel databases, **separate from the real DB**:
   - `umucyo_dev` (restored from a fresh verified dump of the real DB);
   - `umucyo_laravel_test` for PHPUnit.

   Both live on 3307. `platform/.env` points to `umucyo_dev`, and `phpunit.xml` points to
   `umucyo_laravel_test`, with a `*_test` guard. Creating them is a restore, so it **needs
   approval (CLAUDE.md §6)**.
5. Baseline: `php artisan schema:dump` from `umucyo_dev`, recorded as run in the
   dev/test DBs only. **No Laravel table or `migrations` row in `bar_management_db`.**
6. Verification:
   - `php artisan test` passes;
   - the legacy suites still pass on the isolated copy;
   - the legacy app is unaffected on port 80;
   - the real DB schema and row counts are unchanged.
7. Report, then stop. No commit or push without approval.

**Decision needed from the owner:** approve B1 as above (or with changes). Separately,
say whether to commit this checkpoint and correct the documentation drift listed in §4.
