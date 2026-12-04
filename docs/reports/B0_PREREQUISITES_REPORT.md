# B0 – Prerequisites Report (2026-11-27)

**Scope (D-019 … D-022):** B0.1 Git safety · B0.2 migration 003 **rehearsal only** ·
B0.3 legacy regression/reference tests · B0.4 MariaDB 10.11 **rehearsal** · B0.5 this report.
> **Current status (reconciled 2026-11-28):** sections 1–8 describe the B0 work as
> first delivered, when the real DB was still unmodified. Afterwards the owner approved
> two real-DB steps, both **completed**: **migration 003 applied** to the real DB (D-023,
> §9) and the **real DB moved to MariaDB 10.11.19 on 127.0.0.1:3307** (D-024, §10).
> The MariaDB 10.4 copy remains an **untouched fallback**. Final pre-commit review:
> `docs/reports/B0_FINAL_PRECOMMIT_REVIEW.md`.

At the end of B0.1–B0.5 (before D-023/D-024) the real database was verified unmodified:
`schema_migrations` = 001, 002; 14 nullable `organization_id`; 8 org FKs; 1 scoped unique;
no test rows. No Laravel or Composer install, no XAMPP or strict-mode change, no
protected-file change, no commit. Labels: [V] verified by command.

---

## 1. Completed work

| Item | Result |
|---|---|
| Decisions | D-019 backend first; D-020 architecture (Laravel 13, PHP 8.4, Eloquent, Blade, `/api/v1`, Sanctum session cookies, `organization_user`, SUPER_ADMIN model, legacy fallback, single writer); D-021 B0 limits; D-022 push incident |
| B0.1 Git | Reviewed (§2). **Incident:** the branch had been pushed before the B0 instructions arrived (D-022) |
| B0.2 Migration 003 | Designed, pre-checked, rehearsed on 3 isolated copies (10.4 ×2, 10.11 ×1); rollback proven. **Later applied to the real DB (D-023, §9)** |
| B0.3 Tests | New `tests/legacy_reference_test.php` (**92 checks**) + report fingerprint; login test counter bug fixed |
| B0.4 MariaDB 10.11 | Dump → restore rehearsal: schema, all values and financial totals identical; legacy app passes on PHP 8.4 + 10.11. **Real DB later moved (D-024, §10)** |

## 2. B0.1 – Git and project safety [V]

- **Branch:** `phase-3-s1-tenant-correctness` @ `8e816e3`, tracking
  `origin/phase-3-s1-tenant-correctness`.
  - **The push happened on 2026-11-27** in reply to "Approve, start B0", before the
    B0 instructions said not to push. Recorded as D-022.
  - `master` (local and remote) is still `5bdf5ce`. No merge, no PR.
  - The pushed commit holds no `.env`, dumps, logs or secrets (scan of commit contents).
- **Other branches** are kept untouched: `master`, `phase-1-production-readiness`,
  `phase-2-multitenancy`, `phase-3-saas-modernization`, `phase-3-s0-safety` (all at or
  before `5bdf5ce`).
- **Uncommitted (preserved):**
  - `DECISIONS.md` (D-019…D-022) and `PROJECT_STATUS.md`;
  - `docs/reports/` (migration status audit + this report);
  - `database/migrations_pending/` (003 draft, pre-check, rollback);
  - `tests/legacy_reference_test.php`, `tests/reference/legacy_report_fingerprint.json`;
  - `tests/console_login_test.php` (counter fix).

**Recommended Git procedure (each step on your approval):**
1. Review `git diff` and `git status`.
2. Commit B0 on the same branch, e.g. *"B0: migration 003 draft + rehearsal, legacy
   reference tests, B0 report"* (code, tests and docs only; no dumps).
3. Push the branch (`git push`); it already tracks the remote.
4. Open a PR from `phase-3-s1-tenant-correctness` to `master` only when you want S0/S1/B0
   on `master`.
5. Keep `phase-3-s0-safety` (no unique commits) or delete it locally. Your choice.
6. If the early push should be undone: `git push origin --delete
   phase-3-s1-tenant-correctness`. That deletes the remote copy only; your local branch
   stays.

**Recommended backup procedure:**
- **Before any approved real-DB change:**
  `mysqldump --single-transaction --routines --triggers --events --hex-blob
  --default-character-set=utf8mb4` **without `--databases`** →
  `C:\umucyo-backups\<date>_<step>_bar_management_db.sql` + `.sha256`.
- Verify: trailer line, 31 `CREATE TABLE`, and a restore into a `*_test` DB with a table
  comparison.
- **Off-machine copy:** `C:\umucyo-backups` currently exists **only on this laptop**.
  Copy the dumps to an encrypted external drive or cloud folder after each backup [risk §6].

## 3. B0.2 – Migration 003 rehearsal

### 3.1 Inputs verified on the real DB (read-only) [V]

- **14 nullable `organization_id` columns:**
  - audit_logs, bar_areas, cash_sessions, cash_transactions, categories, customers,
    expenses, expense_categories, products, purchases, sales, stock_adjustments,
    stock_movements, suppliers;
  - none has an index or FK on `organization_id`; all are `int(10) unsigned` like
    `organizations.id`.
- **NULLs and orphans:** 0 NULL in 13 tables; 0 orphan organization ids anywhere.
- **The 20 NULL `audit_logs` rows:**
  - **17 `login`** rows of user 1 (organization 1), so the organization can be derived;
  - **3 `login_failed`** rows with no user (unknown username), so no organization exists.
- **Duplicates blocking scoped unique keys:** none on any of the 11 planned keys.

### 3.2 Design change for your approval

**`audit_logs` gets an index and FK but stays NULLABLE.** Platform-level events, such
as a failed login for an unknown name, belong to no organization. The 17 derivable rows
are backfilled; the 3 stay NULL. The other 13 tables get **NOT NULL + index + FK**.
The global unique keys stay for now; dropping them is a later migration 004, once the
code uses per-organization sequences.

### 3.3 Exact SQL (files kept out of the runner's folder)

`database/migrations_pending/` (so `composer migrate` cannot apply it by accident; also
web-denied by `database/.htaccess`). *After approval (D-023) the migration file was moved
to `database/migrations/`; the pre-check and rollback scripts stay in `migrations_pending/`.*

- **`20261127_003_tenant_constraints.sql`** (sha256 `662c73fc5271…`):
  1. `UPDATE audit_logs a JOIN users u ON u.id = a.user_id SET a.organization_id = u.organization_id WHERE a.organization_id IS NULL;`
  2. For each of the 13 tables: `MODIFY organization_id INT UNSIGNED NOT NULL, ADD INDEX idx_<t>_organization`, then `ADD CONSTRAINT fk_<t>_organization FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT`.
  3. `audit_logs`: `ADD INDEX idx_audit_logs_organization` + `fk_audit_logs_organization` (nullable kept).
  4. Scoped uniques:
     - `uq_categories_name_org (organization_id, name)`;
     - `uq_products_code_org (organization_id, product_code)`;
     - `uq_products_barcode_org (organization_id, barcode)`;
     - `uq_suppliers_code_org (organization_id, supplier_code)`;
     - `uq_customers_code_org (organization_id, customer_code)`;
     - `uq_sales_receipt_org (organization_id, receipt_no)`;
     - `uq_purchases_reference_org (organization_id, reference_no)`;
     - `uq_expenses_code_org (organization_id, expense_code)`;
     - `uq_expense_categories_name_org (organization_id, name)`;
     - `uq_bar_areas_name_org (organization_id, name)`;
     - `uq_bar_tables_area_code (area_id, code)`.
- **`003_precheck.sql`**: read-only checks (must be 0 except the expected audit counts).
- **`20261127_003_tenant_constraints.rollback.sql`**: structural rollback (drops only
  what 003 adds; never data).

### 3.4 Rehearsal results [V]

| Check | Result |
|---|---|
| Fresh source dump | `2026-11-27_b0_pre003_bar_management_db.sql` (124,902 B, sha256 OK, 31 tables, no `USE`) |
| Apply on `umucyo_r003_test` (10.4) with the runner's exact `multi_query` logic | **41 statements, 1.57 s, recorded** in `schema_migrations` |
| Data after migration vs a second restore of the same dump | **29 tables value-identical**; `audit_logs`: exactly **17 rows** NULL→1 (login of user 1); `schema_migrations`: +1 row; 3 `login_failed` stay NULL |
| Note on checksums | `CHECKSUM TABLE` changes when only nullability changes (control test: identical values 1892657171 → 825227291), so values were compared row by row instead |
| Enforcement probes | NULL org → `ERROR 1048`; unknown org → FK `ERROR 1452`; **omitted org** (non-strict mode turns it into 0) → FK `ERROR 1452`; nothing written |
| Legacy suites on the migrated copy | cross-tenant 36/37 (C5 only), login 15/15, acceptance 31/31, render 7/7, **reference 92/92** |
| Rollback rehearsal (`umucyo_r003b_test`) | 003 then rollback: **schema identical to the original** (columns, nullability, indexes, uniques, FKs); 0.55 s |
| Full-restore path | Dump restores into a fresh DB in **1.5 s** (31 tables) |
| On MariaDB 10.11 (`umucyo_m1011_test`) | Pre-check identical; applied in 1.69 s; legacy suites + reference 92/92 pass |

**Recovery procedure (if a real run stops part-way; DDL auto-commits):**
1. Run `003_precheck.sql` and list the `idx_*_organization`, `fk_*_organization` and
   `uq_*_org` objects that exist.
2. Either run the remaining statements, or run the rollback script and delete the
   `schema_migrations` row.
3. Last resort: restore the verified pre-migration dump.

## 4. B0.3 – Legacy regression / reference tests [V]

**New `tests/legacy_reference_test.php`:**
- refuses any non-`*_test` DB (exit 2);
- creates a **fresh organization per run**;
- uses the application's own service functions;
- expectations were computed by hand from the business rules.

| Area | Checks (all PASS) |
|---|---|
| Purchasing | Pending purchase doesn't move stock; confirm 2 crates → +40 at 700; one movement; partial cash payment 5000 (balance 23000, cash out); overpay and zero payment refused |
| Weighted-average cost | (40×700 + 20×760)/60 = **720**; +10 @ 800 → **734.0351**; cancelling restores **720**; cancel refused when goods were used |
| POS checkout | 1 crate + 3 bottles = 22000; −23 bottles; `unit_cost` frozen 720; cost_total 16560; movements 40→37; cash in; organization tagged; credit sale 10000/4000/**6000** debt; credit-limit refusal; insufficient stock; negative discount; cashier discount refused; refused sales change no stock |
| Cancellation | Status cancelled (row kept); +23 stock; `sale_cancel` movements at frozen cost; cash refund 22000 |
| Debts | 7000 pays the oldest debt (6000) first, the rest partial (balance 2000); customer debt 2000; cash in; a sale with repayments can't be cancelled |
| Cash | Expected = 50000 + 30000 − 29000 = **51000**; MoMo expense outside the drawer; after the offline sale **53000**; close without a note on a 1000 shortfall refused; with a note: expected 53000 / counted 52000 / **variance −1000**; no movement after close |
| Reports (15) | All 15 run with a valid shape; gross profit revenue **13000** / COGS **9360** / profit **3640**; net profit **1440**; stock value **5138.25**; damaged **36701.76**; supplier balance **46200**; customer debt **2000**; expenses **2200**; purchases **51200** (cancelled excluded); low stock 1; expired 0; cash reconciliation 1 session |
| Offline sync | Cash sale accepted once (stock 7→5); **replay = duplicate, nothing created**; invalid key rejected; offline credit sale rejected and logged; MoMo expense accepted; `sync_log` tagged with the organization |
| Isolation | 2nd organization: revenue 0, can't find or cancel the sale, no cash session; replaying the other org's key creates nothing and doesn't reveal its result |

| Platform | Result |
|---|---|
| PHP 8.2 + MariaDB 10.4 (`umucyo_test`) | **92/92** |
| PHP 8.2 + 10.4 with migration 003 (`umucyo_r003_test`) | **92/92** |
| PHP 8.4 + MariaDB 10.11 with 003 (`umucyo_m1011_test`) | **92/92** |
| **Report fingerprint across the three** | **Identical** (`tests/reference/legacy_report_fingerprint.json`) |

**Also fixed:** `tests/console_login_test.php` initialises its counters. "15 passed,
0 failed" now prints without the PHP 8.4 warning.

**Note:** there are **15** reports (weekly and monthly sales are separate reports
sharing one builder); earlier documents said 14.

## 5. B0.4 – MariaDB 10.11 preparation [V]

| Check | Result |
|---|---|
| Versions | XAMPP 8.4.28: PHP 8.4.28, **MariaDB 10.11.19** on **127.0.0.1:3307** (non-strict, 64 MB packets, utf8mb4, dynamic rows), started from the new Control Panel; legacy 10.4.32 on 3306 unchanged |
| Restore | Pre-003 dump → `umucyo_m1011_test` in **1.0 s** |
| Schema 10.4 vs 10.11 | **Identical** (536 lines: columns/types/defaults/collations, indexes, FKs + rules, engines) |
| Data | **31/31 tables value-identical**, 1,137 rows |
| Financial/stock totals | Identical (stock, value at cost, prices, unit prices, credit limits, debts, cash opening, draft orders, 62 FKs) |
| Legacy app on PHP 8.4 + 10.11 | cross-tenant 36/37, login 15/15, acceptance 31/31, render 7/7, reference 92/92; also after 003 |

**Procedure for the real move** (executed on 2026-11-27 after D-024; results in §10):
1. Freeze writes briefly.
2. Fresh verified dump from 10.4.
3. `CREATE DATABASE bar_management_db` on 3307 (utf8mb4_unicode_ci).
4. Restore.
5. Compare schema, values and totals (the scripts above).
6. Point the app's `.env` to `127.0.0.1:3307`.
7. Smoke test.

The 10.4 database stays untouched as the fallback until you approve retiring it (still the case).

## 6. Remaining risks

1. **Backups are on one disk only** (`C:\umucyo-backups`): add an off-machine encrypted copy.
2. **Migration 003 is not atomic** (DDL auto-commits). This is mitigated by rehearsal,
   the pre-check, the rollback script and the 1.5 s restore.
3. **Global unique keys remain.** Two organizations still share code sequences until
   migration 004 plus per-organization generators.
4. **C5 backup/restore is still whole-database.** Blocked on the SUPER_ADMIN design
   (D-010/D-020).
5. **No automated test** for the table-tab offline actions (`table_*` sync types) or
   the Playwright PWA suite (stale `BASE`, needs Node packages). The service-level
   flows are covered by acceptance.
6. **Test databases accumulate rows** (the reference test commits by design):
   `umucyo_test`, `umucyo_r003_test`, `umucyo_m1011_test`. All disposable.
7. **Isolated databases created during B0** (none touches the real DB): 10.4:
   `umucyo_r003_test`, `umucyo_r003b_test`, `umucyo_r003c_test` (plus the earlier
   `umucyo_test` and `umucyo_restore_drill`); 10.11: `umucyo_m1011_test`. Dropping them
   needs your approval.
8. **N9** `dev_router.php` (protected) still lacks pretty-URL support.
9. **Local DB security:** legacy 10.4 root has no password and listens on all
   interfaces (dev machine).
10. **Added 2026-11-28 – unguarded tests now point at the real DB by default.** Since
    D-024, `.env` selects the real DB, and `tests/acceptance.php` (writes and deletes),
    `tests/render.php` and `tests/console_login_test.php` have no `*_test` guard. Always
    set `DB_DATABASE` to a `*_test` DB (CLAUDE.md §14). Guards are proposed in the
    pre-commit review.
11. **Added 2026-11-28 – MariaDB 10.11 is not a Windows service.** It must be started
    from the new Control Panel after every reboot.

## 7. Required approvals (status reconciled 2026-11-28)

1. ~~**Apply migration 003 to the real DB**~~ – **approved (D-023) and completed (§9).**, including the audit_logs design decision
   (§3.2). The procedure: fresh backup → pre-check → apply (move the file into
   `database/migrations/` and run `scripts/migrate.php`) → verify → suites on a copy.
2. ~~**The real MariaDB 10.4 → 10.11 move**~~ – **approved (D-024) and completed (§10)**;
   003 was applied on 10.4 first, then the database was moved.
3. **Commit B0 and push** (§2). Decide whether to keep or delete the earlier-pushed
   remote branch. **Still open** (see the pre-commit review).
4. **Off-machine backup location.**
5. **Dropping the isolated rehearsal databases** (optional housekeeping).
6. Still open from earlier: test-data deletion (D-011), N9 `dev_router.php`, and
   whether legacy test/debug scripts move to S3 clean-up.

## 8. Recommendation for starting B1

**Start B1 only after approvals 1–3**, so the Laravel baseline adopts the **constrained**
schema on the **target engine**:
1. ~~Apply 003 to the real DB~~ – done (D-023).
2. ~~Move to MariaDB 10.11 and run all legacy suites there~~ – done (D-024); reference
   92/92 holds on PHP 8.2 and 8.4.
3. Commit and push – **open**.

**Then B1 (separate approval: installing Laravel and Composer packages):**
- `C:\composer\composer84.cmd create-project laravel/laravel platform "^13.0"`, then
  `php artisan install:api` (Sanctum, D-020);
- `.env` → `127.0.0.1:3307`, `bar_management_db`;
- baseline via `php artisan schema:dump` of the corrected DB, marked as run;
- a Laravel test DB (`umucyo_platform_test`);
- first deliverable: PHPUnit green plus a baseline check that the Laravel-side schema
  equals the legacy schema.

B2 (Eloquent models) follows the plan in
`docs/reports/COMPLETE_MIGRATION_STATUS_2026-11-27.md` §9. The parity target for every
backend module is `tests/legacy_reference_test.php` plus the report fingerprint.

---

## 9. Addendum – Migration 003 applied to the real DB (2026-11-27, D-023)

| Step | Result [V] |
|---|---|
| Fresh backup | `C:\umucyo-backups\2026-11-27_apply003_pre_bar_management_db.sql` (sha256 OK, 31 tables, no `USE`); restored into `umucyo_bk003_test` → **31/31 tables value-identical to the live DB** |
| Pre-check (real DB) | null_org 0, orphans 0, duplicates 0, audit 17 derivable / 3 stay NULL; recorded checksums of 001/002 match the files |
| Apply | File moved to `database/migrations/`; `scripts/migrate.php`: "Skipped 001, Skipped 002, **Applied 003**, Migrations are current" (exit 0, 1.87 s). The pre-check and rollback scripts stay in `database/migrations_pending/` |
| Verify (real DB) | `schema_migrations` 001–003; only `audit_logs` nullable; 22 org FKs; 76 FKs in total; 3 `login_failed` rows NULL; **29 tables value-identical** to the backup; `audit_logs` exactly 17 rows (login, user 1 → org 1); `schema_migrations` +1 |
| Enforcement (real DB) | Insert without organization rejected by `fk_categories_organization` (rolled back, 0 rows) |
| Regression (copy of migrated DB `umucyo_post003_test`) | cross-tenant 36/37 (C5), login 15/15, acceptance 31/31, render 7/7, **reference 92/92** |
| Live app | Login page 200 on port 80 (PHP 8.2) and 8080 (PHP 8.4) |
| Post-migration dump | `C:\umucyo-backups\2026-11-27_apply003_post_bar_management_db.sql` + `.sha256` |

**Pending at that time:** the MariaDB 10.11 move (since completed, §10), commit/push,
off-machine backups, dropping the isolated `*_test` databases.

## 10. Addendum – Real database moved to MariaDB 10.11 (2026-11-27, D-024)

| Step | Result [V] |
|---|---|
| Pre-checks | 10.11.19 running on 127.0.0.1:3307 (non-strict); no `bar_management_db` there yet; no `.env`; last activity on 10.4 at 15:12 (move at 22:47) |
| Final dump (10.4, after 003) | `C:\umucyo-backups\2026-11-27_move1011_from104_bar_management_db.sql` (sha256 OK, 31 tables, 76 FKs, no `USE`) |
| Restore on 10.11 | 0.9 s |
| Compare 10.4 vs 10.11 | **Schema identical** (574 lines), **31/31 tables value-identical** (1,138 rows), totals identical (stock, values, prices, credit, debts, cash, 76 FKs, 1 nullable org column, migrations 001–003) |
| Switch | New `.env` with **only** `DB_HOST=127.0.0.1`, `DB_PORT=3307`, `DB_DATABASE=bar_management_db`, `DB_USERNAME=root`, `DB_PASSWORD=` (git-ignored; `/.env` → 403 on 80 and 8080). APP_* defaults unchanged (`production`, debug off) |
| App on 10.11 | `connection.php` under PHP 8.2.12 and 8.4.28 → `10.11.19-MariaDB / 3307 / bar_management_db`; login pages 200 on 80 and 8080; 10.11 connection counter rises with page loads |
| No write lost | After the switch, frozen 10.4 and live 10.11: **31/31 tables identical** |
| Suites on a copy of live 10.11 (`umucyo_live1011_test`) | PHP 8.2 and 8.4: cross-tenant 36/37 (C5), login 15/15, acceptance 31/31, **reference 92/92**, render all screens OK |
| Test fix found during the run | `tests/render.php` took the newest sale of *any* organization and expected user 1 to see its receipt; S1 isolation correctly refused it. The test now checks that user 1 sees **its own** organization's receipt and does **not** see another's (both PHP versions OK) |
| Dumps | `…_move1011_from104_…` (source) and `…_move1011_on1011_…` (taken with the 10.11 mysqldump), both with `.sha256` |

**Operations:** MariaDB 10.11 runs from `C:\xamp84\xampp-control.exe` and is **not a
Windows service**, so it must be started after each reboot. The old 10.4 services
(`Apache2.4`, `mysql`) still start automatically; the 10.4 copy of `bar_management_db`
is a **frozen fallback**. Don't edit it, for example via the old phpMyAdmin.
**Rollback:** delete `.env` → the app returns to 10.4 (consistent with 10.11 as of 22:47;
anything written to 10.11 afterwards would need to be copied back).
