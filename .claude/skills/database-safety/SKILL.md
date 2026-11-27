---
name: database-safety
description: Protect the Umucyo Bar MySQL/MariaDB database (bar_management_db) – schema, records, primary keys, foreign keys, tenant indexes, financial history and audit records – and establish a safe Laravel migration baseline that adopts existing tables. Use before writing, reviewing or running any migration, schema change, data fix, import, backup, restore or SQL that writes data, and when setting up Laravel migrations.
---

# Database safety

## Purpose

Ensure no change can lose, corrupt or silently alter business data, and that every
change can be recovered from a verified backup.

## When to use

- Writing or reviewing a SQL or Laravel migration, or any schema change.
- Data fixes, imports, backfills, backup/restore (including the in-app
  `restore_database_backup`).
- Creating the Laravel baseline for the existing schema.

## Workflow

1. **Inspect**: read the schema sources (`database/schema.sql`, `upgrade-v2.1.sql`,
   `upgrade-v2.2-offline.sql`, `database/migrations/*.sql`) and, read-only, the live
   `information_schema` and `schema_migrations`. Record the affected tables, row counts,
   FKs and indexes.
2. **Design** an additive change: add a nullable column → backfill → set `NOT NULL` →
   add index/FK. Tenant tables use `organization_id INT UNSIGNED NOT NULL` + index + FK to
   `organizations(id) ON DELETE RESTRICT` + organization-scoped unique keys. Backfills
   assign organization `1` unless the owner decides otherwise.
3. **Legacy migrations**: a new file `database/migrations/YYYYMMDD_NNN_description.sql`.
   Never rename, reuse or edit an applied file (SHA-256 checksums in `schema_migrations`).
   MySQL DDL auto-commits, so document the manual recovery for a partial failure at the
   top of the file.
4. **Laravel baseline** (when approved):
   - Generate the baseline from the existing schema (`php artisan schema:dump` against
     a restored copy, or a hand-written baseline migration). Record it as already run
     in Laravel's `migrations` table on existing databases, so it never executes there.
   - New Laravel migrations are additive only. `down()` must not drop business tables or
     columns that hold data; for those, document the forward fix instead.
   - Keep `schema_migrations` (legacy) and `migrations` (Laravel) consistent. Agree one
     runner per change.
5. **Backup before any approved write**:
   `C:\xampp\mysql\bin\mysqldump.exe --single-transaction --routines --triggers -u root bar_management_db > database\backup\<date>_before_<change>.sql`
   (`database/backup/` is git-ignored).
6. **Verify the backup**: size > 0, the trailer `-- Dump completed`, restore it into a
   scratch DB (`bar_management_db_restore_test`), and compare row counts.
7. **Apply** on a local/test database first, only after owner approval.
8. **Compare before and after**: row counts, sums of money columns, the total of
   `products.quantity_in_stock`, FK and index lists. Explain every difference.

## Project-specific requirements

- Current state (verified 2026-11-27, re-verify): 31 InnoDB tables, 62 FKs, 22 tables with
  `organization_id`, both `20261115_*` migrations applied.
- All FKs are `ON DELETE RESTRICT` except `audit_logs.user_id SET NULL`. Never weaken this.
- Financial and stock tables: `sales`, `sale_items`, `payments`, `purchases`,
  `purchase_items`, `stock_movements`, `stock_adjustments`, `cash_sessions`,
  `cash_transactions`, `customer_debts`, `debt_payments`, `expenses`, `audit_logs`,
  `sync_log`.

## Safety restrictions

Prohibited without explicit, per-action owner approval **and** a verified backup:
- `DROP` (database/table/column/index/FK), `TRUNCATE`, `RENAME TABLE`;
- `DELETE`/`UPDATE` without a narrow primary-key `WHERE`, or any of them on
  financial/stock tables;
- changing PKs, auto-increment values, FK rules or money precision;
- running `scripts/migrate.php`, `database/*.sql`, the in-app restore, Laravel `migrate`,
  or seeders.

Always prohibited: `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `db:wipe`,
replacing the existing database, deleting historical records, committing real dumps, and
anything run against production from this environment.

## Verification

- Migration review checklist: no destructive statements, correct ordering, FK targets
  exist, types match the referenced columns, indexes on new FKs, utf8mb4, no hard-coded
  environment values.
- Backup verified and restore-tested. Before/after comparison recorded.

## Deliverables

- Migration file(s) with a risk note: tables, row counts, lock/time impact, recovery.
- The backup path and its verification result. Commands run with their real output.
- A clear statement of what was **not** executed and what still needs approval.
