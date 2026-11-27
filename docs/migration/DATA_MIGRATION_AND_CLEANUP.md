# Data Migration and Cleanup

**Status: Proposal (2026-11-27). Nothing executed. Every item is approval-gated and
requires a verified backup and restore test first** (`database-safety`).

## 1. Current data (read-only snapshot) [V]

- Exact `COUNT(*)` on 2026-11-27 (S0-D): sales, sale_items, payments, purchases,
  purchase_items, cash_transactions, stock_movements, stock_adjustments, customer_debts,
  debt_payments, expenses, sync_log = **0 rows**. **`cash_sessions` = 1**: an **open**
  session (id 1, organization 1, opening balance 0.00, opened 2026-11-15 16:42 by user 1).
  `audit_logs` = 309. Total 1,136 rows in 31 tables.
- Master data: 7 products, 13 units, 6 categories, 8 expense categories, 3 customers,
  3 suppliers, 4 users (all organization 1), 2 organizations, 2 locations.
- Probable test residue [A]: 154 `bar_areas`, 162 `bar_tables`, 152 `table_sessions`,
  152 `orders`, 152 `order_items` (all organization 1).
- `audit_logs`: 294 rows, 19 with NULL organization (16 login, 3 login_failed).

### 1.1 Test-data inventory (read-only, 2026-11-27, D-011: classify before any deletion) [V]

| Data | Count | Organization | Created | Classification | Evidence |
|---|---|---|---|---|---|
| `bar_areas` "Main Hall", "Terrace" (ids 1–2) | 2 | 1 | 2026-11-14 19:44:52 | **Real/seed: keep** | seed names |
| `bar_tables` T01–T10 (ids 1–10, areas 1–2) | 10 | via area 1–2 | 2026-11-14 19:44:52 | **Real/seed: keep** | |
| `bar_areas` named `Render Area xxxx` | 152 | 1 | 2026-11-14 19:44–21:14 | **Test residue** | created by `tests/render.php:107` |
| `bar_tables` coded `RTxxxx` (in those areas) | 152 | via area | same window | **Test residue** | `tests/render.php:109` |
| `table_sessions` status `open` | 152 | 1 | 20:48–21:14 | **Test residue** (all in Render areas) | `render.php:111` `open_table_session` |
| `orders` state `draft`, channel TABLE | 152 | 1 | same | **Test residue** (all on those sessions; 0 orphans) | `render.php:116` `add_draft_item` |
| `order_items` (qty 1, product 7 "Red Wine 75cl") | 152 | 1 | same | **Test residue**; drafts never touched stock (0 `stock_movements`), and no `sales`/`sale_items` reference them | |
| Organization 2 `te2` "Second Organization" + location `SEC` | 1 + 1 | 2 | 2026-11-16 10:24 | **Test fixture** | `tests/Helpers/Tenant.php:28-29,111-120` |
| Org 2 data: 1 category, 1 customer; 0 users, 0 products | 2 rows | 2 | – | **Test residue** from `cross_tenant_test.php` | |

Notes: the residue was created on 2026-11-14, **before** the multi-tenancy migrations.
Its 152 open sessions clutter the floor view. Any rerun of `tests/render.php` against the
real DB adds more (area/table inserts succeed). **Nothing has been modified or deleted.**
Deletion needs a separate approval after S0's verified backup (D-011).

## 2. Items

| # | Item | Proposed action | Safety | Decision |
|---|---|---|---|---|
| D1 | Table-tab test residue | Identify the rows created by test runs (names/codes from `tests/acceptance.php`, timestamps) and list the ids for owner review; delete in FK order (order_items → orders → table_sessions → bar_tables → bar_areas) **only for approved ids** | Backup + restore test; transaction; row counts before/after | P-008 |
| D2 | Organization 2 `te2` | Confirm whether it is test data. If so, keep it as the tenancy test fixture in **test DBs only** and remove it from the real DB after approval | Same | P-008 |
| D3 | NULL org backfill | Part of migration 003: audit_logs from `users.organization_id`, others → 1 | Pre-check queries | S2 |
| D4 | MariaDB 10.4 → 10.11 move | `mysqldump --single-transaction --routines --triggers` from 10.4 → restore into XAMPP 8.4's 10.11 → compare row counts and checksums (`CHECKSUM TABLE`) for every table | Old XAMPP kept untouched until verified | P-002 |
| D5 | Membership backfill | Additive `organization_user` from `users.organization_id`, `role_id` | Idempotent insert | P-006 |
| D6 | Seed/demo data | Laravel seeders only for test/demo DBs, guarded by `app()->environment(['local','testing'])` plus a DB name check | Never on real data | – |
| D7 | Default passwords | The seed users use `Admin@123` [V README]. Force a reset before any real use | – | before launch |

## 3. Verification for any data change

1. Backup file verified (size, trailer, restore into a scratch DB).
2. Pre-counts of affected tables saved.
3. The change runs in a transaction where possible (DML), or as documented DDL steps.
4. Post-counts, plus FK and orphan checks. Legacy test suite on a copy DB.
5. A log entry in `PROJECT_STATUS.md` with date, approver and backup file name.
