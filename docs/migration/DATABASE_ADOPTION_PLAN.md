# Database Adoption Plan

**Status:** proposal of 2026-11-27, **updated 2026-12-04**. Migration 003 was applied to the
real database (D-023), the database moved to MariaDB 10.11.19 (D-024), and the Laravel
baseline was implemented on copies only (B1/B1.1, §5). §2 was regenerated from the live
schema [V]. Every further change requires a verified backup and owner approval
(`database-safety`).

## 1. Principles

- The existing database is the source of truth. **Adopt it; never recreate it.**
- Fix the schema first (migration 003, legacy runner), then take the Laravel baseline
  from the corrected schema (`php artisan schema:dump` on a restored copy) and record it
  as already run. All later Laravel migrations are additive.
- Never run `migrate:fresh`, `db:wipe`, `DROP TABLE`, `TRUNCATE`, destructive seeders or
  unapproved mass updates.

## 2. Table → model mapping [V live schema 2026-12-04, R models]

> **Regenerated 2026-12-04 (B1.1)** from `information_schema` of the live
> `bar_management_db` on MariaDB 10.11.19, read-only, **after migration 003**. The
> 2026-11-27 version (pre-003: nullable `organization_id`, 62 FKs, global-only uniques)
> is superseded. The model names and relationships to build in B2 follow
> `docs/reports/B1_FINAL_REVIEW_2026-12-04.md` §10.

Totals [V]:
- **31 InnoDB tables**, utf8mb4_unicode_ci, and **76 FKs**. All FKs are `RESTRICT`
  except `audit_logs.user_id` (`SET NULL`).
- **22 tables** carry `organization_id` with a FK to `organizations`. All are NOT NULL
  except `audit_logs`.
- **11 organization-scoped unique keys**, plus **18 global unique keys** that stay until
  migration 004.
- No triggers, views, routines or generated columns.
- **Primary keys:** INT UNSIGNED `id`, except BIGINT for `audit_logs` and `sync_log`.
  `schema_migrations` uses `migration` varchar as its key.
- **Money:** `decimal(15,2)`. Columns marked **4dp** are `decimal(15,4)` costs.
- **Quantities:** always integer base units.
- **Other column types:** 26 enum columns, 4 `tinyint(1)` flags, and
  `sync_log.payload` longtext (JSON text).

The "Organization" column below shows `organization_id`. The "Other FKs" column lists
every non-organization FK (54 + 22 organization FKs = 76).

| Table | Organization | Other FKs (column→table) | Unique keys | Timestamps | Decimal columns |
|---|---|---|---|---|---|
| `audit_logs` | nullable + FK | user_id→users (SET NULL) | – | created_at | – |
| `bar_areas` | NOT NULL + FK | – | (name); (organization_id,name) | created_at | – |
| `bar_tables` | – | area_id→bar_areas | (area_id,code); (code) | created_at | – |
| `cash_sessions` | NOT NULL + FK | closed_by→users, opened_by→users | – | **none** | opening_balance, expected_closing, counted_closing, variance |
| `cash_transactions` | NOT NULL + FK | cash_session_id→cash_sessions, recorded_by→users | – | created_at | amount |
| `categories` | NOT NULL + FK | – | (name); (organization_id,name) | created_at, updated_at | – |
| `customers` | NOT NULL + FK | – | (customer_code); (organization_id,customer_code) | created_at, updated_at | credit_limit, current_debt |
| `customer_debts` | NOT NULL + FK | customer_id→customers, sale_id→sales | – | created_at, updated_at | original_amount, paid_amount, balance |
| `debt_payments` | NOT NULL + FK | cash_session_id→cash_sessions, customer_debt_id→customer_debts, customer_id→customers, received_by→users | – | **none** | amount |
| `expenses` | NOT NULL + FK | cash_session_id→cash_sessions, expense_category_id→expense_categories, recorded_by→users | (expense_code); (organization_id,expense_code) | created_at | amount |
| `expense_categories` | NOT NULL + FK | – | (name); (organization_id,name) | created_at | – |
| `locations` | NOT NULL + FK | – | (organization_id,code) | created_at | – |
| `orders` | NOT NULL + FK | created_by→users, table_session_id→table_sessions | – | created_at | – |
| `order_items` | NOT NULL + FK | order_id→orders, product_id→products, served_by→users, unit_id→product_units | – | **none** | unit_price_snapshot, unit_cost_snapshot (4dp) |
| `organizations` | – | – | (slug) | created_at | – |
| `payments` | – | received_by→users, sale_id→sales | – | **none** | amount |
| `products` | NOT NULL + FK | category_id→categories | (barcode); (organization_id,barcode); (organization_id,product_code); (product_code) | created_at, updated_at | purchase_price, avg_cost (4dp), selling_price |
| `product_price_history` | – | changed_by→users, product_id→products, unit_id→product_units | – | **none** | selling_price, previous_price |
| `product_units` | – | product_id→products | (product_id,unit_name) | created_at | selling_price |
| `purchases` | NOT NULL + FK | cancelled_by→users, confirmed_by→users, created_by→users, supplier_id→suppliers | (organization_id,reference_no); (reference_no) | created_at, updated_at | total_cost, amount_paid, balance |
| `purchase_items` | – | product_id→products, purchase_id→purchases, unit_id→product_units | – | **none** | unit_cost, cost_per_base_unit (4dp), total_cost |
| `roles` | – | – | (name) | created_at | – |
| `sales` | NOT NULL + FK | cancelled_by→users, cash_session_id→cash_sessions, customer_id→customers, discount_by→users, sold_by→users, table_session_id→table_sessions | (organization_id,receipt_no); (receipt_no) | created_at | subtotal, discount, total_amount, amount_paid, credit_amount |
| `sale_items` | – | order_item_id→order_items, product_id→products, sale_id→sales, unit_id→product_units | – | **none** | unit_price, unit_cost (4dp), subtotal, cost_total |
| `schema_migrations` | – | – | – | **none** | – |
| `stock_adjustments` | NOT NULL + FK | adjusted_by→users, product_id→products | – | created_at | – |
| `stock_movements` | NOT NULL + FK | created_by→users, product_id→products | – | created_at | unit_cost (4dp) |
| `suppliers` | NOT NULL + FK | – | (organization_id,supplier_code); (supplier_code) | created_at, updated_at | – |
| `sync_log` | NOT NULL + FK | – | (client_id) | **none** | – |
| `table_sessions` | NOT NULL + FK | assigned_waiter_id→users, closed_by→users, opened_by→users, table_id→bar_tables | – | **none** | – |
| `users` | NOT NULL + FK | role_id→roles | (email); (username) | created_at, updated_at | – |

**Rules for B2 models (from this inventory):**
- **Timestamps per model:** `$timestamps = false` where the table has neither column,
  and `UPDATED_AT = null` where it has only `created_at`. Otherwise Eloquent writes
  columns that do not exist.
- **Decimal casts as strings:** `decimal:2` / `decimal:4`, never float. Quantities as
  `int`.
- **Legacy names:**
  - `users.password_hash` (expose it via `getAuthPassword()`, not a `password` column);
  - `users.full_name`;
  - `users.status` enum;
  - receipt and reference codes keep their legacy names.
- **No migration in B2:** models must not need a schema change. Any proposed column or
  index is a separate, approved additive migration.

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

## 4. Migration 003 design (legacy runner; applied to the real DB 2026-11-27, D-023)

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

## 5. Laravel baseline (implemented in B1, 2026-12-04)

1. A verified dump of the post-003 real DB was restored into **`umucyo_dev`**.
   `php artisan umucyo:adopt-baseline` creates Laravel's `migrations` table there and
   records `0001_01_01_000000_adopt_existing_schema` as run. That migration is a no-op
   (its `up()` refuses if the legacy tables are missing, and its `down()` always
   refuses).
2. `php artisan schema:dump` → `platform/database/schema/mariadb-schema.sql`, holding 31 + 1
   tables, 76 FKs and the baseline row. `DROP` statements are stripped automatically after
   every dump.
3. **`umucyo_laravel_test`** (empty) gets the tables when `migrate` loads the dump. It is
   byte-identical to `umucyo_dev`.
4. **Guards:**
   - `migrate` is refused on a populated DB without the baseline row;
   - destructive commands are prohibited;
   - the live DB is refused by its actual connected name.

   The real `bar_management_db` is **not** adopted. Adopting it at cutover needs its own
   approval.
5. New tables (`organization_user`, `sessions`, `cache`, `jobs`, `failed_jobs`) are
   additive Laravel migrations, approved one by one. `down()` never drops data-bearing
   business tables.
6. `schema_migrations` stays (legacy history). From cutover on, Laravel migrations are
   the only runner.

## 6. SQL mode (D-014)

Strict mode stays **off** until a compatibility review (every legacy insert and update
checked for implicit defaults and truncation, plus the legacy test suite run with strict
mode on a test DB) and **explicit owner approval**. Today invalid values are silently
converted [V]. Laravel's MySQL connection enables strict mode by default
(`'strict' => true`); until approval, the Laravel connection config must match the
server setting, and that choice is itself part of the review.

**Implemented 2026-12-04 (B1.1):** `platform/config/database.php` sets `strict => false`
with `modes` = the server's `NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION`, and
`timezone => +02:00`. A test asserts that the session `sql_mode` equals the server's.

## 7. Laravel-owned tables after the baseline (B3, 2026-12-04, P-018)

Applied **only to the copies** (`umucyo_laravel_test`, then `umucyo_dev` after the verified
backup `C:\umucyo-backups�6-12-04_b3_pre_umucyo_dev.sql`). The real `bar_management_db`
does **not** have them; it receives them only at the approved cutover (fresh backup, separate
approval). `down()` refuses; rollback = leave the tables unused (the legacy app ignores them).

| Migration | Table | Columns / keys | Data |
|---|---|---|---|
| `2026_12_04_000001_create_organization_user_table` | `organization_user` | `id`, `organization_id`, `user_id`, `role_id`, `status enum(active,suspended)`, `invited_by`, `joined_at`, timestamps; `UNIQUE(organization_id,user_id)`, index `(user_id,status)`; 4 FKs RESTRICT | Backfilled: one active membership per user from `users.organization_id`/`role_id` (umucyo_dev: 4/4, 0 mismatches [V]). Kept in step by `umucyo:reconcile-memberships` during coexistence |
| `2026_12_04_000002_create_platform_admins_table` | `platform_admins` | `id`, `full_name`, `username` UNIQUE, `email` UNIQUE, `password_hash`, `status enum(active,disabled)`, `last_login_at`, `created_by` (self-FK RESTRICT), `disabled_at`, timestamps | Empty; first admin only via `umucyo:platform-admin:create` (P-017) |

After B3 the copies have 31 legacy tables + `migrations` + these 2 (81 FKs = 76 legacy + 5).
`users`, `roles` and every business table are unchanged [V column MD5].
