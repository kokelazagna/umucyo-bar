# System Audit – Umucyo Bar BSSBMS – 2026-11-27

**Type:** mandatory read-only first audit (CLAUDE.md §18, `system-audit` skill).
**Branch:** `phase-3-saas-modernization` @ `5bdf5ce` (same commit as `master` and
`phase-2-multitenancy`).
**Status:** findings only. **Nothing was changed.** The roadmap in §12 awaits owner
approval.

Labels: **V** = verified (file:line or command), **A** = assumed, **U** = unknown.

---

## 1. Executive summary

The legacy application has a solid core. It uses prepared statements, CSRF on POST, role
checks in every controller, one transaction per workflow with row locks, a guard against
negative stock, a cost frozen at sale time, weighted-average purchase cost, reversing
cancellations, a POS one-time token and offline idempotency.

The **multi-tenant phase is only half applied**:

- **Reads** in most master-data models are scoped by `organization_id`, but **writes are
  not**. Fourteen insert paths never set `organization_id`.
- Tables whose `organization_id` is `NOT NULL + FK` will therefore **reject inserts**.
  Table tabs, credit sales, debt payments, **all offline sync** and user creation are
  expected to fail. Where the column is nullable, new rows get NULL and become invisible
  to scoped reads (receipts and sale cancellation).
- **Dashboard, reports, tables, cash sessions, debts and backups are not scoped**, so
  financial data leaks across organizations. Backup/restore operates on the **entire
  database of every tenant**.
- The live schema **does not match the documentation**: 14 tables have a nullable
  `organization_id` with no FK, and none of the organization-scoped unique keys exist,
  although migration 002 is recorded as applied.
- **Test and debug scripts are reachable over HTTP**, and one of them writes to and
  deletes from financial tables.

**Recommendation:** don't start the Laravel migration yet. First run a short
stabilization (Phases S0–S2 in §12) on the legacy app. Each phase is small and
reversible, and each needs approval.

## 2. Scope and method

Read-only commands only:
- `git branch/status/log/diff/show/hash-object`;
- file reads and `grep`;
- `information_schema`, `SHOW` and `SELECT` against the local `bar_management_db`;
- `scripts/lint.php` and `scripts/verify-case-sensitive-paths.php`;
- error-message summaries from `storage/logs/*.log`;
- `sha256sum` of the migration files.

**Not run:** the CLI tests (`tests/*.php`) and the Playwright offline script. They write
to the real database, which a read-only audit doesn't allow. Every runtime consequence
below is therefore inferred from code and schema (labelled **U** for runtime).

Environment:
- PHP 8.2.12 (XAMPP) and MariaDB 10.4.32, `sql_mode = NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION`,
  utf8mb4_unicode_ci.
- Node 22.19.0.
- **No `.env` file**, so the defaults apply: DB user `root` with an empty password, and
  `APP_ENV`/`APP_DEBUG` fall back to `production`/`false` (`app/config/app.php:59-64`).
- Organizations: `1 Default Organization` and `2 Second Organization (te2)`, both
  active. Four users, all in org 1 (one each of owner, manager, cashier and
  stock_manager).

## 3. Git state and protected files

- Untracked files: the new instruction and documentation files only (`CLAUDE.md`,
  `.claude/`, `docs/{architecture,design,migration,operations}/`).
- `git diff HEAD` is empty and there are no stashes. **V**
- The six protected files (`.htaccess`, `dev_router.php`,
  `app/Helpers/tenant_context.php`, `app/Middleware/auth.php`,
  `app/Models/stock_model.php`, `app/Models/user_model.php`) are byte-identical to
  `HEAD`. **V**
- Commit `5bdf5ce` made these changes:
  - added `RewriteBase /umucyo-bar`;
  - in `dev_router.php`, routed `?url=` requests through `route.php`;
  - **removed the organization-status check from `sync_login()`**;
  - selected `organization_id` instead of a non-existent `organizationStatus` in
    `get_user_role_status()`;
  - bound the two missing tenant parameters in `search_stock_movements()`;
  - added helpers to `tenant_context.php`.

  The organization status is still enforced per request by
  `require_active_organization()` (`route.php:73`). **V**

## 4. Findings

### Critical

| # | Finding | Evidence | Label | Recommendation |
|---|---|---|---|---|
| C1 | Tenant **inserts omit `organization_id`** for sales, stock_movements, stock_adjustments, cash_sessions, cash_transactions, orders, order_items, table_sessions, customer_debts, debt_payments, sync_log, users, audit_logs and bar_areas | `sale_model.php:85,98,146`; `stock_model.php:96,104,115`; `cash_service.php:56,74`; `table_model.php:36,245,301,311`; `debt_service.php:78`; `sync_service.php:126`; `user_model.php:95`; `audit_model.php:55` | V | Set `organization_id` from `current_organization_id()` (or the parent row) in every insert |
| C2 | Tables with `organization_id NOT NULL` + FK (orders, order_items, table_sessions, customer_debts, debt_payments, sync_log, users) will reject these inserts. Opening a table tab, adding rounds, credit sales, debt payments, **every offline sync push** and creating users are expected to fail | live schema (`information_schema.COLUMNS`/`KEY_COLUMN_USAGE`) + C1. Non-strict mode gives 0, which fails the FK | V (code+schema), runtime U | Fix with C1; then run the acceptance, offline and cross-tenant tests on a test DB |
| C3 | Where the column is nullable, new rows get NULL, and scoped reads hide them. A new sale is not found by `find_sale` (`WHERE s.organization_id = ?`), so receipts and cancellation break, and new stock movements are invisible in stock history | `sale_model.php:37-47`; `stock_model.php:27-31` | V (code), runtime U | Fix with C1, then backfill (S2) |
| C4 | **Cross-tenant data exposure.** The dashboard, reports, floor/tables, open cash session, debts and settings price queries ignore the organization | `dashboard_model.php:29,40,53,54`; `report_model.php:14,30,39,68`; `table_model.php:14,24` (62 queries, 0 tenant references); `cash_service.php:13,133`; `debt_service.php` (0 tenant references); `settings_model.php:14` | V | Scope every query (`multi-tenancy-security`) and extend the cross-tenant tests |
| C5 | **Backup/restore covers all tenants.** Download dumps every table of every organization, including password hashes. Restore executes `DROP TABLE` + `CREATE` + `INSERT` for the whole database, so any organization's owner can read or wipe all tenants | `backup_service.php:32-58`; `backup_model.php:31`; `backup_controller.php:10,49-72` | V | Restrict to a platform administrator, or build per-organization export/import; decide before any second real tenant |
| C6 | **Scripts and data reachable over HTTP.** Only the root `.htaccess` exists, and existing files bypass the rewrite. `tests/*.php` and `scripts/demo_login.php` have no CLI guard; only `migrate.php` has one. `tests/acceptance.php` creates and then deletes sales, cash, stock, table and product rows in the configured DB and uses the real open cash session. `database/*.sql`, `storage/logs/*` and any future `.env` are also served | `find . -name .htaccess` → 1; `acceptance.php:142-148,255-297` | V (config); A (Apache serves the project folder, as in XAMPP) | Deny `tests/`, `scripts/`, `database/`, `storage/`, `app/` and dotfiles, and add CLI guards. In production, point the docroot at a `public/` directory |

### High

| # | Finding | Evidence | Label | Recommendation |
|---|---|---|---|---|
| H1 | **Schema drift.** 14 tables (products, sales, cash_sessions, cash_transactions, stock_movements, stock_adjustments, purchases, customers, suppliers, categories, expenses, expense_categories, bar_areas, audit_logs) have a **nullable** `organization_id` with **no FK**. The README and `database/migrations/README.md` claim NOT NULL + FK | `information_schema`: tenant FKs exist only on users, locations, orders, order_items, table_sessions, customer_debts, debt_payments, sync_log; migration 001 lines 33-61 add and backfill only | V | New migration 003: backfill → NOT NULL → index + FK (`database-safety`) |
| H2 | **No organization-scoped unique keys.** Migration 002 §4 (lines 105-128) is absent from the live DB, yet 002 is in `schema_migrations`. Global uniques remain (`products.product_code` and `barcode`, `categories.name`, `suppliers.supplier_code`, `customers.customer_code`, `sales.receipt_no`, `purchases.reference_no`, `expenses.expense_code`, `expense_categories.name`, `bar_areas.name`, `bar_tables.code`, `users.username` and `email`), so a second tenant collides with the first | `information_schema.STATISTICS`. Logs: 1× `Key column 'code' doesn't exist` (the column is `supplier_code`), then 13× `Duplicate column name 'organization_id'` (DDL auto-commits) | V symptom; how 002 came to be recorded U | Migration 003 with the correct columns. Decide which global keys stay global (e.g. `users.username`) |
| H3 | **Migration runner blocked on Windows.** The checksums in `schema_migrations` equal the LF versions of both files, but `core.autocrlf=true` checks them out as CRLF, so `scripts/migrate.php` would exit with "Migration checksum changed" | `sha256sum` vs `tr -d '\r' \| sha256sum`; `git config core.autocrlf` = true | V | Add `.gitattributes` (`*.sql text eol=lf`), or hash normalized line endings in the runner |
| H4 | The organization status is not checked at login (`login_user`). It is enforced on the next request by `require_active_organization()`, which returns a bare 403 page, not a friendly message | `auth.php:80-103`; `route.php:73`; `tenant_context.php:137-152` | V | Check at login with a clear message |
| H5 | **Test residue in the real DB:** 154 `bar_areas`, 162 `bar_tables`, 152 `orders`, `order_items` and `table_sessions`, while `sales` = 0 | `information_schema.TABLES` row counts | V counts; A cause (repeated acceptance runs with failed cleanup) | Confirm with the owner, back up, then clean it in an approved data fix |
| H6 | **The cross-tenant test is broken** ("Value of type null is not callable" at `cross_tenant_test.php:128`, plus stray `DEBUG` output), so isolation cannot currently be proven automatically | `storage/logs/application-2026-11-1*.log`; `cross_tenant_test.php:120-130` | V | Repair first; it is the safety net for S1 |

### Medium

| # | Finding | Evidence | Label |
|---|---|---|---|
| M1 | `RewriteBase /umucyo-bar` is hard-coded, contradicting its own comment ("No RewriteBase"); it breaks a deployment at a domain root | `.htaccess:8,23` | V |
| M2 | `sql_mode` lacks `STRICT_TRANS_TABLES`, so truncation and missing values are silently converted | `SELECT @@sql_mode` | V |
| M3 | No login throttling or lockout. `auth/logout` runs on GET (logout CSRF). The session cookie has no `secure` flag (needed under HTTPS). Handlers don't enforce the HTTP method; they rely on reading `$_POST`, so a GET finds id 0 | `auth_controller.php:17-18,33-52`; `auth.php:18-23`; `app_helper.php:93-112` | V |
| M4 | `scripts/lint.php` exits 1: a parse error in the debug script `tests/_test_head3.php` | lint run (125 files OK, 1 error) | V |
| M5 | The logs show repeated fatal errors during the tenant refactor (undefined `category_tenant_id()` and similar, a redeclared `current_organization_id()`, a missing `app/Tests/Helpers/Tenant.php`). They are resolved in the current code, but this shows the refactor was never run end to end | `storage/logs/*` | V |
| M6 | `login_user` reads `organization_name`, which `find_user_by_username` doesn't return (warning) | `auth.php:99`; log 2026-11-27 | V |
| M7 | 19 `audit_logs` rows (login/login_failed) have NULL `organization_id` | `SELECT … WHERE organization_id IS NULL` | V |
| M8 | Fonts come from Google Fonts and are cached by the service worker from the CDN, which hurts privacy and first-offline use | `layouts/main.php:7-9`; `public/sw.js:40` | V |
| M9 | `organization_where()` references a non-existent `organization_status` column (unused today, but a trap) | `tenant_context.php:166-174`; schema | V |

### Low

| # | Finding | Evidence | Label |
|---|---|---|---|
| L1 | README is outdated: 21 tables/38 FKs (actual 31/62), WAMP folder `bssbms3mod`, `Console_login_test.php` (actual lowercase) | `README.md` | V |
| L2 | `offline.spec.js` is a Node script (not `@playwright/test`), and its `BASE` is `http://localhost/bssbms3modn` | `tests/browser/offline.spec.js:13-16` | V |
| L3 | Debug scripts in `tests/` (`_debug_tenant*.php`, `_test_head*.php`). Empty `print.css`/`app.js`. Unused `style.css` | file listing | V |
| L4 | UI: 13 px base font, contrast failures (`#9a9aaf` 2.76:1, `#7b5cf5` 4.48:1), duplicate sidebar icons, three font stacks, template-derived look | `docs/design/DESIGN_SYSTEM.md` §1 | V |

### What works (verified in code)

- Every query in the reviewed code goes through prepared statements via
  `executeQuery()` (`php_helper.php:63`). No string-built user input was seen in the
  reviewed queries.
- CSRF is verified on every POST (`route.php:88-92`). The session is regenerated at login
  (`auth.php:92`). The account is re-read on every request (`route.php:64`). There is an
  inactivity timeout (`auth.php:27-35`).
- Every controller calls `require_role` (§5).
- Workflows run in one transaction with `FOR UPDATE`: sales (`sale_service.php:60-203`),
  cancellation (`:214-291`), purchase confirm (`purchase_service.php:86-100`), cash close
  (`cash_service.php:133`) and debt payment (`debt_service.php:31-38`).
- Stock can't go negative (`sale_service.php:85`). `unit_cost` is frozen from `avg_cost`
  (`:100,171`). Weighted-average cost is applied on purchase
  (`purchase_service.php:95`). Stock movements are written with the balance.
- The POS one-time token stops duplicate sales (`pos_controller.php:68-90`). Offline
  idempotency: `client_id` is recorded before the action, with a UNIQUE key
  (`sync_service.php:121-140`).
- FKs: 61 `RESTRICT` and 1 `SET NULL` (`audit_logs.user_id`), as documented.
- The case-sensitive path check passes. 125 of 126 PHP files lint clean.

## 5. Feature inventory

Roles: the owner always passes `has_role`. `require_role([])` means owner only.

| Module | Actions | Roles (`require_role`) | Offline |
|---|---|---|---|
| auth | login, logout | public / logged-in | – |
| dashboard | index | manager, cashier, stock_manager | cached page |
| pos | index, checkout | manager, cashier | **sale (cash/MoMo, walk-in)** |
| sale | index, receipt, cancel | manager, cashier; cancel: manager | – |
| table | index, session, open, serve, void, settle, transfer, merge, close | manager, cashier; 3 actions manager-only | **draft round, served round, tab payment** |
| customer | index, create, edit, store, update, toggle, statement | manager, cashier; some manager-only | – |
| debt | pay | manager, cashier | – |
| product | index, create, edit, store, update, toggle | manager, stock_manager | – |
| category | index, store, update, toggle | manager, stock_manager | – |
| supplier | index, create, edit, store, update, toggle, history | manager, stock_manager | – |
| purchase | index, create, store, show, confirm, cancel, pay | manager, stock_manager | – |
| stock | index, adjustments, adjust, store | manager, stock_manager | – |
| expense | index, create, store | manager | **expense (cash/MoMo)** |
| cash | index, session, open, close, deposit, withdraw | manager, cashier; 2 manager-only | – |
| report | index, show, month, weeks, year | manager, stock_manager | – |
| settings | index | manager | – |
| user | index, create, edit, store, update, toggle, audit | owner | – |
| backup | index, download, restore | owner | – |
| sync | data, push | logged-in (+ CSRF) | endpoint |

Source: `grep "case '…'"` and `require_role` in `app/Controllers/*`. The sidebar role
map (`partials/sidebar.php`) matches.

## 6. Database summary (live, read-only)

- **31 InnoDB tables, 62 FKs** (61 RESTRICT, 1 SET NULL). Both `20261115_*` migrations
  are recorded in `schema_migrations` (2026-11-15 and 2026-11-16).
- **Tenant coverage:** 22 tables have `organization_id`.
  - NOT NULL + FK (8): users, locations, orders, order_items, table_sessions,
    customer_debts, debt_payments, sync_log.
  - Nullable, without FK (14): see H1.
  - Without the column (child or lookup tables): bar_tables, payments, sale_items,
    purchase_items, product_units, product_price_history, roles, organizations,
    schema_migrations.
- **Approximate row counts:** audit_logs 294, bar_areas 154, bar_tables 162, orders /
  order_items / table_sessions 152, products 7, product_units 13, categories 6,
  expense_categories 8, customers 3, suppliers 3, users 4, organizations 2, locations 2.
  All financial tables (sales, payments, purchases, cash_*, stock_*, debts, expenses,
  sync_log) are 0.
- **Types:** money is `decimal(15,2)` (23 columns) and `decimal(15,4)` (5 columns);
  quantities are `int` in the base unit.
- **Drift:** `schema.sql`, the upgrades and the migrations don't reproduce the live
  schema (H1, H2). A fresh install from the files would differ from this database (U:
  exact differences not diffed).

## 7. Tests and CI

| Check | Result |
|---|---|
| `scripts/lint.php` | **Fail (exit 1)**: parse error in `tests/_test_head3.php`; 125 files OK |
| `scripts/verify-case-sensitive-paths.php` | **Pass** |
| `tests/render.php`, `console_login_test.php`, `cross_tenant_test.php`, `other_feature_test.php`, `acceptance.php` | **Not run** (they write to the real DB). The logs show `cross_tenant_test.php` failing at :128 |
| `tests/browser/offline.spec.js` | **Not run** (needs a test user; `BASE` is stale) |
| CI `.github/workflows/quality.yml` | Path check + lint only; it would currently fail on lint (A: CI runs the same script) |

Gaps: no automated test for tenant inserts, dashboard/report scoping or backup scope; no
Laravel tests; no responsive or accessibility tests.

## 8. UI observations

See `docs/design/` (approved 2026-11-27). In short: the look is derived from a template
(`design.css` header), three font stacks, a 13 px base, contrast failures, no dark mode,
reduced-motion handled only on login, an ungrouped sidebar with duplicate icons, no top
bar or user menu, and an empty print stylesheet. The 41 views are listed in
`docs/design/SCREEN_INVENTORY.md`.

## 9. Laravel readiness

| Item | Status |
|---|---|
| PHP 8.3+ required by the approved target | **Blocker**: local PHP 8.2.12 (V) |
| Database | MariaDB 10.4.32 is end-of-life (V). Laravel 13's minimum MariaDB version is **U**; verify on laravel.com before choosing |
| Auth bridge | Feasible: `users.password_hash` via `password_hash()`; roles table; organization on the user (V) |
| Schema baseline | `php artisan schema:dump` from a restored copy **after** S2, so the baseline is the corrected schema (A) |
| Tenancy in Eloquent | A global scope + `creating` hook. It only works once the schema enforces NOT NULL + FK (S2) |
| Order | As in `docs/migration/README.md`. Offline sync goes last |

## 10. Hosting and cost (estimates, not quotes)

- One Linux VPS (2 vCPU, 2–4 GB RAM, about 50 GB SSD) running Nginx, PHP-FPM and
  MariaDB/MySQL: about **USD 6–24/month**, depending on the provider and region.
- Encrypted off-server backups on object storage: about **USD 1–5/month** at this data
  size.
- Domain: about **USD 10–20/year**. TLS: Let's Encrypt, free.
- Total: about **USD 8–30/month**. Scale out only when measured load requires it.

## 11. Risks and rollback

| Risk | Mitigation / rollback |
|---|---|
| Fixing tenant writes changes runtime behaviour | Small changes per module, tests first, legacy behaviour otherwise unchanged; revert the commit |
| Migration 003 (NOT NULL/FK/unique) fails mid-way (DDL auto-commits) | Verified backup + restore test; pre-checks for NULLs and duplicates; written recovery steps |
| Removing global unique keys | Only after the scoped keys exist; one key per step |
| Blocking web access to folders breaks something that relied on it | Test the app pages after the change; the rule can be reverted instantly |
| Cleaning test residue deletes real data | Owner confirmation, backup, delete by verified test ids only |
| PHP/DB upgrade breaks the legacy app | Upgrade a copy first; run lint + tests on it |

## 12. Proposed roadmap (awaiting owner approval, not executed)

1. **S0 – Safety:**
   - Deny web access to `tests/`, `scripts/`, `database/`, `storage/`, `app/` and
     dotfiles, and add CLI guards to the test and debug scripts.
   - `.gitattributes` with `*.sql text eol=lf` (or a normalized checksum).
   - Take and verify a backup of `bar_management_db`.
   - Restore `cross_tenant_test.php` to a working state.
2. **S1 – Tenant correctness:**
   - `organization_id` on every tenant insert.
   - Scope the dashboard, reports, tables, cash, debts, settings and sync snapshot.
   - Restrict backup/restore (platform admin or per-organization).
   - Organization check at login.
   - Cross-tenant tests for each module.
3. **S2 – Schema hardening (migration 003):**
   - Backfill the NULL org rows.
   - NOT NULL + index + FK on the 14 tables.
   - Organization-scoped unique keys with the correct column names, then review the
     global keys.
   - Decide on STRICT mode.
   - Update the ERD and README.
4. **S3 – Clean-up:**
   - Remove or relocate the debug scripts and fix lint.
   - Clean the test residue (approval).
   - Fix `offline.spec.js` and the README.
   - Run the full test suite on a test DB.
5. **L – Laravel:** only after S0–S2 pass. Platform upgrade (PHP 8.3+, a supported DB),
   baseline, auth bridge, then the first read-only module.

Each step happens on a branch, with its tests, a diff review, a documentation update and
an owner approval gate.

## 13. Open questions for the owner

1. Who may back up and restore: each organization's owner (per-organization export), or
   only a platform administrator?
2. Is organization 2 (`te2`) test data? May the residual test rows (H5) be removed after
   a backup?
3. The PHP 8.3+/DB upgrade path locally: a newer XAMPP, Laragon, or Docker?
4. Should usernames and emails stay globally unique (one login across organizations) or
   become per-organization?
5. Is STRICT SQL mode acceptable after S2 (recommended)?
