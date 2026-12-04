# B2 – Eloquent Models Report

**Date:** 2026-12-04
**Branch:** `phase-4-b1-laravel-foundation` (on top of `1766408`)
**Status:** built and tested; **committed on owner approval** ("Commit B2 (no push)"), not pushed.
**Instruction:** owner checkpoint 2026-12-04, "Execution in focused batches B2–B6".
**Scope:**
- `COMPLETE_MIGRATION_STATUS_2026-11-27.md` §9, row B2;
- `B1_FINAL_REVIEW_2026-12-04.md` §10, sub-steps B2.1–B2.4;
- the map in `B2_B12_EXECUTION_MAP.md`.

Labels: **[V]** verified by command.

## 1. What was built (all in `platform/`)

| Sub-step | Files |
|---|---|
| **B2.1 Tenancy primitives** | `app/Support/Tenancy/TenantContext.php` (a scoped singleton that starts empty; `require()` throws; `runFor()` restores the previous context); `OrganizationScope`; `BelongsToOrganization`; `TenantContextMissing`; `TenantViolation`. Registered in `AppServiceProvider::register()` |
| **B2.1 Ledger guards** | `app/Models/Concerns/AppendOnly.php`, `PreventsDeletion.php`, `app/Exceptions/ImmutableRecordException.php`, `app/Support/Database/GuardedBuilder.php`, `app/Models/BaseModel.php` |
| **B2.1 Enums** | 19 backed enums in `app/Enums/` covering the **26 enum columns** with the exact schema values and order (shared sets: `ActiveStatus` ×5, `PaymentMethod` ×3, `SessionStatus` ×2) |
| **B2.2 Reference models** | `Organization`, `Role`, `Location`, `User` (legacy columns: `password_hash` via `$authPasswordName`, no remember token, hash hidden, `status` enum) |
| **B2.3 Master data** | `Category`, `Product`, `ProductUnit`, `ProductPriceHistory`, `Supplier`, `Customer`, `ExpenseCategory`, `BarArea`, `BarTable` |
| **B2.4 Transactions/ledgers** | `Purchase`, `PurchaseItem`, `StockAdjustment`, `StockMovement`, `Sale`, `SaleItem`, `Payment`, `CashSession`, `CashTransaction`, `CustomerDebt`, `DebtPayment`, `Expense`, `TableSession`, `Order`, `OrderItem`, `SyncLog`, `AuditLog` |
| **Test factories** | `UserFactory` (rewritten for the legacy columns), `OrganizationFactory`, `RoleFactory`. Test-only; there are no seeders |
| **Strict modes** | `Model::preventLazyLoading()` and `preventAccessingMissingAttributes()` outside production (CLAUDE.md §13 N+1) |

**30 models for 31 tables:** `schema_migrations` deliberately has no model (B1 review §10).
§9 says "31 models", and this is the only difference. All 76 FKs are covered (§9 still
says "62", conflict C-3 in the map).

### Rules as implemented

- **Tenant-owned models (21):**
  - Reads are scoped to `TenantContext` and **fail closed** (`TenantContextMissing`) when
    no organization is set.
  - Inserts take `organization_id` from the context. A mass-assigned value is ignored;
    an explicitly set foreign value throws `TenantViolation`.
  - `organization_id` can never change on update.
  - Raw bulk `insert`/`upsert` are refused (they would skip the hook). Single-row
    `save()`/`create()` still work, because they run after the hook.
- **`users` (the 22nd table with `organization_id`) is not globally scoped.**
  - A login looks a user up by the globally unique username (D-013) before a context
    exists.
  - With `organization_user` (P-006, B3) a user may have several organizations.
  - `organization_id` is not fillable. B3 decides the membership checks.
- **`audit_logs`:** a platform event without a context may keep `organization_id` NULL
  (D-023 design). With a context, the row gets the organization. Tenants never see
  platform rows.
- **Child tables without `organization_id`** (`bar_tables`, `payments`, `product_units`,
  `product_price_history`, `purchase_items`, `sale_items`): not scoped by themselves. They
  must be reached through their scoped parent, and B3+ Policies check the parent
  (LARAVEL_PROJECT_STRUCTURE §3).
- **Append-only** (never updated or deleted, including in bulk):
  - `stock_movements`, `cash_transactions`, `audit_logs`;
  - `product_price_history`, `stock_adjustments`, `debt_payments`, `expenses`.
- **Never deleted** (cancel instead): `sales`, `sale_items`, `payments`, `purchases`,
  `purchase_items`, `customer_debts`, `cash_sessions`, `users`.
- The legacy code was checked first [V]: it never runs `UPDATE`/`DELETE` on the
  append-only tables or `DELETE` on the never-deleted ones. It does delete draft
  `order_items` and `product_units`, so those stay deletable. It also updates `payments`
  and `sync_log`, so those are not append-only.
- **`truncate()` is refused on every model.**
- **Casts:**
  - money `decimal:2` and costs `decimal:4`, as exact strings, never floats;
  - quantities and conversion factors `integer`;
  - `tinyint(1)` → `boolean`;
  - enum columns → enums;
  - dates/datetimes → Carbon.
- **Timestamps per table:**
  - `created_at` + `updated_at`: 7 tables;
  - `UPDATED_AT = null`: 14 tables with `created_at` only;
  - `$timestamps = false`: the 9 tables with their own date columns.

### Known limits (not hidden)

- `DB::table()` / raw SQL bypasses every model guard. Forbidding it for these tables is a
  code-review rule (in the `GuardedBuilder` docblock).
- `Money` arithmetic (BCMath, `bcmath` is present in PHP 8.4 [V]) is **not** built. The
  B2 "decimal policy" is the cast policy above. The arithmetic service belongs to B5 with
  WAC (LARAVEL_PROJECT_STRUCTURE lists it under `Services/`), where its rounding can be
  parity-tested against the legacy formulas.
- Before choosing strict enum casts, `umucyo_dev` (copy of the live data) was checked: 0
  rows with an invalid (`''`) value in all 26 enum columns [V]. An invalid legacy value
  would raise an error on read rather than be silently mis-read.
- No Policies, no login, no routes: B3+.

## 2. Tests (2026-12-04)

| Suite | Result |
|---|---|
| `php artisan test` (PHP 8.4.28, `umucyo_laravel_test`) | **55 passed, 1 skipped, 1 105 assertions** [V] (B1.1: 27 + 1 skipped). The skip is the known B1.1 one (artifact `migrations` table awaiting clean-up approval) |
| New: `Feature/Models/SchemaMappingTest` (7) | Checks against `information_schema`: 30 models = 30 tables; **each of the 76 FKs** has a matching `BelongsTo` (column, table, owner key); all 26 enum columns cast to enums with identical values; every decimal cast to its scale; booleans; integer quantities; fillable explicit, real, never `organization_id`/keys; exactly 21 scoped models; timestamps match the columns |
| New: `Feature/Models/TenancyTest` (11) | Cross-tenant reads invisible (`find` returns null); fail-closed query and insert; mass-assigned `organization_id` ignored; foreign organization refused; organization change refused; bulk insert refused; bulk update stays in the organization; eager-loaded relations stay in the organization; platform audit rows; `runFor` restores |
| New: `Feature/Models/LedgerGuardTest` (7) | Ledger write OK; update/delete refused; bulk update/delete/increment/forceDelete refused; sale/payment delete refused while cancellation works; user delete refused; truncate refused |
| New: `Feature/Models/CastsTest` (3) | `decimal(15,4)` and the 11-digit `decimal(15,2)` maximum round-trip exactly; `WALK_IN` stored upper case; datetimes; the User maps `password_hash` (verifies with `password_verify`) and never serializes it |
| Pint | passed [V] |
| Test data left behind | 0 rows (all inside `DatabaseTransactions`) [V] |
| **Schema unchanged** | Column-definition MD5 identical on `bar_management_db`, `umucyo_dev` and `umucyo_laravel_test` (`977df49d…`, 31 tables, 76 FKs) [V] |
| Real `bar_management_db` | 1 138 rows (exact count, unchanged), no `migrations` table [V]. Laravel never connected to it (refused in code) |
| Legacy suites, isolated `umucyo_live1011_test`, PHP 8.2.12 and 8.4.28 | cross-tenant 36/37 (known C5), reference **92/92**, login 15/15, acceptance 31/31, render all OK [V] |
| Report fingerprint | Regenerated by the reference test: only the `generated` timestamp differed; the committed file was restored (tree clean) [V] |
| `scripts/lint.php` / path check | unchanged: only the pre-existing `tests/_test_head3.php` parse error / passed [V] |

## 3. Files (in the B2 commit)

- **New:**
  - `platform/app/Enums/*` (19);
  - `platform/app/Models/*` (29 new + `BaseModel`; `User` rewritten);
  - `platform/app/Models/Concerns/*` (2);
  - `platform/app/Support/Tenancy/*` (5);
  - `platform/app/Support/Database/GuardedBuilder.php`;
  - `platform/app/Exceptions/ImmutableRecordException.php`;
  - `platform/database/factories/{Organization,Role}Factory.php`;
  - `platform/tests/Feature/Models/*` (5 files);
  - `docs/reports/B2_B12_EXECUTION_MAP.md`;
  - this report.
- **Changed:**
  - `platform/app/Models/User.php`;
  - `platform/app/Providers/AppServiceProvider.php`;
  - `platform/database/factories/UserFactory.php`;
  - `platform/README.md`;
  - `PROJECT_STATUS.md`;
  - `CLAUDE.md` (§2 fact line).

No migration, seeder, route, legacy file, protected file or database changed.

## 4. Phase boundary: B3 needs owner decisions (stop here)

B3 (identity & tenancy) cannot start without:

1. **SUPER_ADMIN data model** (COMPLETE_MIGRATION_STATUS §13 item 7, D-010/D-020): a
   platform-admin flag on `users`, or a separate platform role/table. Not yet decided.
2. **Approval of the B3 additive migrations** (`organization_user` backfilled from
   `users.organization_id`/`role_id`; SUPER_ADMIN storage; `sessions`/`cache`/`jobs` if
   P-016), first on the copies, with a verified backup (CLAUDE.md §6).
3. **Recording P-014** (SQL mode), **P-015** (test DB conventions) and **P-016**
   (drivers) in `DECISIONS.md`.
4. ~~Commit approval for B2~~: given ("Commit B2 (no push)"). Push is a separate approval.

Still open from before:
- clean-up of the two artifact `migrations` tables (`test`, `umucyo_live1011_test`);
- registering MariaDB 10.11 as a Windows service.
