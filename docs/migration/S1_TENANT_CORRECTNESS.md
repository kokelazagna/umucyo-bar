# S1 – Tenant correctness (legacy app) – results

**Date:** 2026-11-27 · **Branch:** `phase-3-s1-tenant-correctness` (from `phase-3-s0-safety`;
uncommitted) · **Approval:** D-018 · **Status:** implemented and verified. Not committed.
No schema change (S2). Labels: [V] verified by test/command.

## 1. What was fixed

| Finding | Fix | Files |
|---|---|---|
| **N1/N2 + 18 more (new: N7)** – 20 queries passed fewer values than `?` placeholders, so they always threw `ArgumentCountError`. Suppliers (all 10 queries), purchases (8) and expenses (2) were unusable | Tenant value passed with the existing `supplier_/purchase_/expense_tenant_id()` helpers | `supplier_model.php`, `purchase_model.php`, `expense_model.php` |
| **N8 (new)** – `purchase_items.organization_id` was referenced but the column doesn't exist (`get_purchase_items`, `get_purchase_item_rows`, `insert_purchase_item`); `insert_expense` had 9 placeholders for 8 values; `insert_expense_category` had 3 columns for 2 values | Items scoped through the parent purchase (`JOIN purchases`); INSERTs corrected | same |
| **C1** – 14 tenant inserts omitted `organization_id` | Every tenant insert stores `current_organization_id()` | `sale_model`, `stock_model`*, `cash_service`, `table_model`, `debt_service`, `sync_service`, `user_model`*, `audit_model` |
| **C2** – inserts into NOT NULL + FK tables (orders, order_items, table_sessions, customer_debts, debt_payments, sync_log, users) failed | Resolved by C1. The acceptance test now opens tabs, serves rounds, settles, voids, transfers and merges | – |
| **C3** – a new sale invisible to its own organization | Resolved by C1 (sale stored with the organization) | – |
| **C4** – about 120 unscoped reads, updates and locks (dashboard, 17 reports, tables module, cash, debts, users, settings, sales list, audit, sync, stock) | `organization_id = ?` added to every read, update, delete and `FOR UPDATE` lock on tenant tables; joins matched on organization; `bar_tables` scoped through `bar_areas`; table update now validates the target area | 20 model/service files + `settings_controller.php` |
| **N5** – customer codes per organization while the unique key is global, so organization 2 could not create customers | `next_customer_code` uses a global sequence (like the other generators) until S2 | `customer_model.php` |
| **N6** – `create_organization()`/`create_location()` always returned 0 | Return `mysqli_insert_id()` | `tenant_context.php`* |
| **H4** – organization status not checked at login | `login_user()` refuses users of inactive organizations | `auth.php`* |
| **M6** – undefined `organization_name` warning at login | `?? ''` | `auth.php`* |

\* protected file, changed under D-018 (diffs reviewed). `.htaccess` changed only in S0-A2.

**Intentionally global (unchanged):**
- Code and number generators (`SUP-`, `CUS-`, `PRD-`, `EXP-`, receipt and purchase
  references), because those keys are still globally unique until migration 003 (S2).
- `username_exists`/`email_exists`, because usernames are globally unique (D-013).
- `touch_last_login`, which only touches the user's own row.
- `find_table_by_code` (codes are globally unique until S2).
- `get_session_view` sub-queries, which run only after a scoped session lookup.

**Not in S1 scope:**
- **C5**: the whole-database backup/restore stays until its SUPER_ADMIN redesign (D-010).

## 2. Test changes (test infrastructure only)

- `tests/cross_tenant_test.php`: the C3 check read `mysqli_insert_id()` after a SELECT
  had reset it, so the id is now captured immediately after the insert.
- `tests/acceptance.php`: runs as user 1 inside its organization (sets
  `$_SESSION['user']`), like a real request. It had passed only because the queries
  were unscoped.
- `tests/render.php`: loads files with canonical casing (`Helpers`, `Middleware`,
  `Models`, `Services`) and the same paths as `route.php`. Mixed casing had made PHP
  load files twice ("Cannot redeclare"), and it would also break on Linux. The session
  now carries the organization.
- `tests/other_feature_test.php`: its `db()` helper was **hard-wired to
  `bar_management_db` (the real DB)**. It now uses `DB_DATABASE` and refuses anything not
  ending in `_test`. Before this fix, one run executed its read queries and one
  `UPDATE bar_tables SET status='available'` on the real DB. That UPDATE was a no-op (the
  row was already available), and the real DB checksums before and after are identical.

## 3. Verification [V]

All runs used the isolated `umucyo_test` (restored from the S0-D backup). The real DB
was snapshotted before the runs and compared after: **31/31 tables, counts and
checksums identical**.

| Check | Result |
|---|---|
| `scripts/lint.php` (PHP 8.2 and 8.4) | 125 OK + 1 pre-existing error in the debug script `tests/_test_head3.php` (S3) |
| `scripts/verify-case-sensitive-paths.php` | Pass |
| `tests/cross_tenant_test.php` | **36 pass, 1 fail** (known C5, out of scope); was 14/18/5 before S1 |
| `tests/acceptance.php` | **31/31 pass** (tabs, rounds, settle, void, transfer, merge, stock/cash rules) |
| `tests/console_login_test.php` | **15 pass**, including login with the H4 check |
| `tests/render.php` | **7/7 screens OK** (dashboard, floor, session, settings owner/manager, cashier views, 403 for the cashier on settings) |
| `tests/other_feature_test.php` (temporary `php -S` on `umucyo_test`) | Steps 1–2 pass (purchase with new supplier, no duplicate). Steps 3–5 fail **because of the test script**: its GETs arrive as POSTs (403 CSRF), and it queries a non-existent `table_sessions.sale_id`. Stale test, S3 |
| Manual HTTP checks (same server) | `purchase/create` GET 200 ×3; **expense with a new "Other" category saved** (`EXP-0001`, organization 1); empty supplier name refused with the right message; no PHP warnings in the server log |

## 4. New findings recorded

- **N7** – 20 placeholder/value mismatches (suppliers, purchases, expenses fully broken). Fixed.
- **N8** – references to the non-existent `purchase_items.organization_id`, plus two
  malformed INSERTs. Fixed.
- **N9** – `dev_router.php` (protected) does not turn pretty URLs into `?url=`, so
  `php -S … dev_router.php` loops on 302. **Not fixed** (needs approval). Tests used a
  temporary router in the session scratchpad.
- **N10** – `tests/other_feature_test.php` targeted the real DB. Fixed (guard).
- **N11** – `tests/render.php` mixed path casing (double inclusion). Fixed.

## 5. Rollback

All changes are uncommitted on `phase-3-s1-tenant-correctness`, and the diff is
reviewable per file. There is no DB change. Reverting the file changes restores the
previous behaviour, including the defects.

## 6. Next

- **S2** (migration 003): NOT NULL + FK on the 14 nullable `organization_id` columns,
  organization-scoped unique keys, then per-organization code sequences. Needs approval
  and a fresh verified backup.
- **S3**: clean up the debug scripts and stale tests (`other_feature_test.php`,
  `_test_head*`), and the test residue (D-011).
- **Decision needed:** N9 (`dev_router.php` fix).
