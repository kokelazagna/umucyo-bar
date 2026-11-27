# Database Adoption Plan

**Status: Proposal (2026-11-27).** Schema facts come from read-only `information_schema`
queries on the local `bar_management_db` (MariaDB 10.4.32) [V]. **No change has been
made.** Every change below requires a verified backup and owner approval
(`database-safety`).

## 1. Principles

- The existing database is the source of truth. **Adopt it; never recreate it.**
- Fix the schema first (migration 003, legacy runner), then take the Laravel baseline
  from the corrected schema (`php artisan schema:dump` on a restored copy) and record it
  as already run. All later Laravel migrations are additive.
- Never run `migrate:fresh`, `db:wipe`, `DROP TABLE`, `TRUNCATE`, destructive seeders or
  unapproved mass updates.

## 2. Table → model mapping [V schema, R models]

| Table | Rows≈ | Org column | FKs (column → table) | Unique keys | Model / relationships |
|---|---|---|---|---|---|
| organizations | 2 | – | – | slug | `Organization` hasMany everything |
| locations | 2 | NOT NULL+FK | organization | (organization_id, code) | `Location` |
| roles | 4 | – | – | name | `Role` |
| users | 4 | NOT NULL+FK | organization, role | username, email | `User` belongsTo Organization (default), Role; belongsToMany Organization via `organization_user` (P-006) |
| categories | 6 | nullable, no FK | – | name **(global)** | `Category` hasMany Product |
| products | 7 | nullable, no FK | category | product_code, barcode **(global)** | `Product` belongsTo Category; hasMany ProductUnit, StockMovement |
| product_units | 13 | via product | product | (product_id, unit_name) | `ProductUnit` |
| product_price_history | 0 | via product | product, unit, changed_by | – | `ProductPriceHistory` |
| suppliers | 3 | nullable, no FK | – | supplier_code **(global)** | `Supplier` hasMany Purchase |
| purchases | 0 | nullable, no FK | supplier, created/confirmed/cancelled_by | reference_no **(global)** | `Purchase` hasMany PurchaseItem |
| purchase_items | 0 | via purchase | purchase, product, unit | – | `PurchaseItem` |
| stock_adjustments | 0 | nullable, no FK | product, adjusted_by | – | `StockAdjustment` |
| stock_movements | 0 | nullable, no FK | product, created_by | – | `StockMovement` (append-only) |
| customers | 3 | nullable, no FK | – | customer_code **(global)** | `Customer` hasMany Sale, CustomerDebt |
| customer_debts | 0 | NOT NULL+FK | customer, sale | – | `CustomerDebt` hasMany DebtPayment |
| debt_payments | 0 | NOT NULL+FK | debt, customer, cash_session, received_by | – | `DebtPayment` |
| cash_sessions | 0 | nullable, no FK | opened_by, closed_by | – | `CashSession` hasMany CashTransaction |
| cash_transactions | 0 | nullable, no FK | cash_session, recorded_by | – | `CashTransaction` (append-only) |
| sales | 0 | nullable, no FK | customer, cash_session, table_session, sold/discount/cancelled_by | receipt_no **(global)** | `Sale` hasMany SaleItem, Payment |
| sale_items | 0 | via sale | sale, product, unit, order_item | – | `SaleItem` |
| payments | 0 | via sale | sale, received_by | – | `Payment` |
| expense_categories | 8 | nullable, no FK | – | name **(global)** | `ExpenseCategory` |
| expenses | 0 | nullable, no FK | category, cash_session, recorded_by | expense_code **(global)** | `Expense` |
| bar_areas | 154 | nullable, no FK | – | name **(global)** | `BarArea` hasMany BarTable |
| bar_tables | 162 | via area | area | code **(global)** | `BarTable` hasMany TableSession |
| table_sessions | 152 | NOT NULL+FK | table, waiter, opened/closed_by | – | `TableSession` hasMany Order; hasOne open Sale |
| orders | 152 | NOT NULL+FK | table_session, created_by | – | `Order` hasMany OrderItem |
| order_items | 152 | NOT NULL+FK | order, product, unit, served_by | – | `OrderItem` |
| sync_log | 0 | NOT NULL+FK | organization | client_id | `SyncLog` |
| audit_logs | 294 | nullable, no FK | user (SET NULL) | – | `AuditLog` (append-only) |
| schema_migrations | 2 | – | – | PK migration | legacy runner table (kept) |

All 31 tables are InnoDB, utf8mb4_unicode_ci. There are 62 FK constraints (61 RESTRICT,
1 SET NULL). Row counts are `TABLE_ROWS` estimates.

## 3. Audit issues → resolution

| # | Issue [V] | Resolution [R] | Stage |
|---|---|---|---|
| 1 | Insert paths omit `organization_id` (14 tables) | S1: fix every legacy insert. Laravel: the `creating` hook makes it impossible to omit | S1, L0 |
| 2 | Nullable `organization_id` on 14 tables | Migration 003: backfill → `MODIFY … NOT NULL` | S2 |
| 3 | Missing FKs to organizations on those 14 | Migration 003: `ADD INDEX` + `ADD CONSTRAINT … ON DELETE RESTRICT` | S2 |
| 4 | No organization-scoped unique keys | Migration 003: add `(organization_id, <key>)` uniques with the **real** column names; then drop the global uniques one per step after verification (P-009 for username/email) | S2 |
| 5 | Migration 002 §4 failed (`code` vs `supplier_code`), yet recorded as applied | Don't edit 002. Migration 003 re-implements §4 correctly. Document 002 as partially applied in `database/migrations/README.md` | S2 |
| 6 | Checksums fail on CRLF checkouts (`core.autocrlf=true`) | `.gitattributes`: `*.sql text eol=lf`, plus re-checkout of the two files (content unchanged, LF hash = recorded) | S0 |
| 7 | Test residue (154 areas, 162 tables, 152 sessions/orders) and organization 2 `te2` | Classify in `DATA_MIGRATION_AND_CLEANUP.md`; delete only approved ids after a backup | S3/approval |
| 8 | Real financial records | Currently **0** sales/purchases/cash/stock/debt/expense rows [V]. Still: never rewrite history; any correction is a new compensating record | always |

## 4. Migration 003 design (legacy runner, not executed)

`database/migrations/20261128_003_tenant_constraints.sql` (date assigned when approved):

1. **Pre-checks** (read-only queries in a companion script). They must all return 0
   before the migration runs: NULL org counts per table, orphan rows, duplicate
   `(organization_id, key)` pairs.
2. Backfill: `UPDATE <t> SET organization_id = 1 WHERE organization_id IS NULL` for the
   14 tables (audit_logs: derive from `users.organization_id` where possible, else 1).
3. `ALTER TABLE <t> MODIFY organization_id INT UNSIGNED NOT NULL`, `ADD INDEX
   idx_<t>_organization`, `ADD CONSTRAINT fk_<t>_organization … ON DELETE RESTRICT`.
4. Scoped uniques: categories (organization_id, name); products (organization_id,
   product_code) and (organization_id, barcode); suppliers (organization_id,
   supplier_code); customers (organization_id, customer_code); sales (organization_id,
   receipt_no); purchases (organization_id, reference_no); expenses (organization_id,
   expense_code); expense_categories (organization_id, name); bar_areas
   (organization_id, name); bar_tables (area_id, code).
5. Global unique removal: a **separate** migration 004 per approval, after the
   application uses the scoped keys.
6. Recovery notes at the top (DDL auto-commits): how to detect partial application and
   resume.

## 5. Laravel baseline

1. Restore the post-003 dump into `umucyo_baseline`. Run `php artisan schema:dump` →
   `platform/database/schema/mysql-schema.sql`.
2. On existing databases: insert the baseline marker into Laravel's `migrations` table
   so nothing re-runs. Fresh installs load the dump.
3. New tables (e.g. `organization_user`, `sessions`, `cache`, `jobs`, `failed_jobs`) are
   additive Laravel migrations. `down()` never drops data-bearing business tables.
4. `schema_migrations` stays (legacy history). From L0 on, Laravel migrations are the
   only runner.

## 6. SQL mode (D-014)

Strict mode stays **off** until a compatibility review (every legacy insert and update
checked for implicit defaults and truncation, plus the legacy test suite run with strict
mode on a test DB) and **explicit owner approval**. Today invalid values are silently
converted [V]. Laravel's MySQL connection enables strict mode by default
(`'strict' => true`); until approval, the Laravel connection config must match the
server setting, and that choice is itself part of the review.
