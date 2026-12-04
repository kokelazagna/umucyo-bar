# B4 – Master Data API Report

**Date:** 2026-12-04
**Branch:** `phase-4-b1-laravel-foundation`, on top of `e88d14e` (B3, local, not pushed)
**Status:** built and tested on the copies only. **Not committed** (commit needs owner approval).
**Update (2026-12-04):** committed on owner approval as `eaee0ca` (not pushed).
**Approval:** owner, "go to b4" (2026-12-04). The handoff said B4 needs no new owner decision.

Labels: **[V]** verified by command or test run. **[C]** read in code, not run.

> **Note on the start prompt.** The text pasted with "go to b4" was the B3 execution prompt
> (B3 is already done and committed as `e88d14e`). B4 was carried out under the owner's own
> words "go to b4", the B4 card in `B2_B12_EXECUTION_MAP.md`, the handoff file and the
> standing rules. No commit, push, migration or schema change was made.

## 1. Scope delivered

| Area | Endpoints (`/api/v1`, Sanctum session + `tenant`) | Ability (B3 role matrix) | Legacy source |
|---|---|---|---|
| Categories | `GET/POST /categories`, `GET/PUT /categories/{id}`, `POST /categories/{id}/toggle` | `catalog.manage` | `category_controller.php`, `category_model.php` |
| Products + units (W2) | `GET/POST /products`, `GET/PUT /products/{id}`, `POST /products/{id}/toggle` | `catalog.manage` | `product_controller.php`, `product_service.php:13,45`, `product_validator.php` |
| Unit conversion + price history (W3) | `PUT /product-units/{id}/conversion`, `GET /product-units/history` | `settings.manage` | `settings_service.php:16`, `settings_model.php` |
| Suppliers | `GET/POST /suppliers`, `GET/PUT /suppliers/{id}`, `GET /suppliers/{id}/history`, `POST /suppliers/{id}/toggle` | `catalog.manage` | `supplier_controller.php`, `supplier_model.php`, `supplier_validator.php` |
| Customers | `GET/POST /customers`, `GET/PUT /customers/{id}`, `POST /customers/{id}/toggle` | `customers.manage`; toggle `customers.toggle`; credit limit + status `customers.credit` | `customer_controller.php`, `customer_model.php`, `customer_validator.php` |

That is 31 API routes in total, 23 of them new in B4 [V `route:list`]. **No database change.**
No migration was run, and the B4 work touched no legacy file and no protected file [V].

### How it is built

- **Role check first.** Route middleware `can:<ability>` runs before validation, like legacy
  `require_role()` (403 before anything else). It uses the B3 Gates on the **current
  membership**.
- **Ownership.**
  - Every id is looked up through the tenant-scoped models, so an id of another
    organization is a **404**.
  - Update Form Requests check the record **before** validating (`FindsRouteRecord`), so the
    answer never depends on another organization's data.
  - Policies combine ability and `ChecksOrganization`: `CategoryPolicy`, `ProductPolicy`,
    `SupplierPolicy`, `CustomerPolicy` and `ProductUnitPolicy` (through the parent product).
- **Form Requests mirror the legacy validators**, with the **legacy messages word for word**:
  `CategoryRequest`, `ProductRequest` (including the selling-unit row rules),
  `UnitConversionRequest`, `SupplierRequest`, `CustomerRequest`.
- **Actions (one transaction each):**
  - `Inventory/CreateProduct`: product, base unit and extra units.
  - `Inventory/UpdateProduct`: locks the product row, removes units first, then updates the
    base unit, then updates or inserts the extra units. Stock quantity and `avg_cost` are
    never written.
  - `Inventory/UpdateUnitConversion`: locks the unit and product, updates them, appends to
    `product_price_history`, and writes the audit row.
  - `Customers/SaveCustomer`.
  - Database errors are mapped to the legacy messages (`ProductErrors`, `DatabaseErrors`).
- **Codes.** `Support/Catalog/LegacyCodes` issues PRD-/SUP-/CUS-#### from the **global**
  sequence, the same SQL as legacy. The global UNIQUE keys stay until migration 004. Only
  the maximum number is read across organizations, never their rows.
- **Audit.** The same actions and detail wording as legacy:
  - categories: `category_create`, `category_update`, `category_active` / `category_inactive`;
  - products: `product_create`, `product_update`, `price_change`, `product_active` /
    `product_inactive`;
  - unit conversion: `unit_conversion_change`;
  - suppliers: `supplier_create`, `supplier_update`, `supplier_*`;
  - customers: `customer_create`, `customer_update`, `credit_limit_change`, `customer_*`.
- **Output.** `MasterDataResource` returns money as 2- or 4-decimal **strings** (never
  floats). `organization_id` is not exposed. Lists are paginated: 12 per page by default
  (legacy `PER_PAGE`), `per_page` 1–100.
- **List filters (same as legacy):**
  - products: `q`, `category`, `status`, `low`;
  - customers: `q`, `status`, `debt`;
  - categories and suppliers: `status`.

### Role-matrix addition (please note)

`customers.credit => ['manager']` was added to `Abilities` and to the expected matrix in
`RoleMatrixTest`. It **copies** the existing legacy check `$isManager = has_role(['manager'])`
(`customer_controller.php:161`), which lets only a manager or the owner set a customer's
credit limit and status. **No permission changed:** the legacy app already behaves this way.

## 2. Parity with the legacy app (acceptance evidence)

**Method.**

1. `tests/parity/master_data_scenario.json` holds 46 steps across the 4 roles: accepted,
   rejected and forbidden actions on every master data feature.
2. `tests/legacy_master_data_reference.php` replays them through the **real legacy
   controllers**. Each action runs in its own child PHP process
   (`tests/parity/legacy_action_runner.php`), because the controllers end in `exit`. The run
   uses a **fresh organization** in the isolated `umucyo_live1011_test`. The result is
   written to `tests/reference/legacy_master_data_fingerprint.json`: each step's outcome and
   messages, plus the normalized end state of 7 tables (shared SQL in
   `tests/parity/master_data_snapshot.php`).
3. `platform/tests/Feature/MasterData/MasterDataParityTest.php` replays the same scenario
   through `/api/v1`, logging in through the real B3 endpoint whenever the acting user
   changes. It requires:
   - every step equal: outcome, plus the exact legacy messages for rejections;
   - every end-state table equal: categories, products, product_units, price_history,
     suppliers, customers, audit_logs (session events excluded).

**Result [V]:**

- **46/46 steps** and **7/7 tables identical**.
- The legacy reference gives the same output on PHP 8.2.12 and 8.4.28. The committed
  fingerprint is from PHP 8.2.
- The test also fails if the fingerprint is stale (it checks the scenario SHA-1).

What the scenario covers:

- **Categories:**
  - create;
  - duplicate name (create and rename);
  - empty name;
  - rename;
  - toggle;
  - owner allowed, cashier forbidden;
  - description trimmed.
- **Products:**
  - create with crate and pack, where the pack price defaults to base price × factor and
    "Pack" is lowercased;
  - rejections: duplicate barcode, price 0, factor 1, unit equal to the base unit, empty
    minimum stock, invalid date;
  - update with a price change (`price_change` audit), a unit update, a unit removal and a
    new unit;
  - removing a unit referenced by the price history → refused and rolled back;
  - category change, status set to inactive, toggle;
  - cashier forbidden.
- **Unit conversion:**
  - extra unit and base unit (the product price follows);
  - base factor ≠ 1, extra factor < 2 and negative price are refused;
  - stock_manager forbidden;
  - history rows and audit text with RWF thousands separators.
- **Suppliers:**
  - create;
  - invalid email, invalid phone and empty name refused;
  - update with emptied fields stored as NULL;
  - toggle;
  - cashier forbidden.
- **Customers:**
  - a cashier's credit limit and status are ignored (0 / active, and kept on update);
  - manager limit, invalid phone, negative limit;
  - an empty limit becomes 0 and an unknown status becomes active;
  - `credit_limit_change` audit;
  - toggle as cashier (forbidden) and manager (blocked → active, active → inactive);
  - stock_manager forbidden.

## 3. Deliberate differences from legacy (all safer; none touches money or stock)

| # | Legacy behaviour [C] | Laravel | Why |
|---|---|---|---|
| 1 | Product/supplier `status` outside active/inactive is stored as `''` (non-strict SQL mode; the validator's default only changes a local copy) | Stored as `active` (the validator's evident intent) | No invalid enum values. Customers already defaulted to `active` in legacy |
| 2 | A category name used in **another** organization hits the global UNIQUE key. `create_category` then fails, but the controller still audits entity 0 and shows "added" | 422 "A category with this name already exists." | Legacy reports a false success. Goes away when migration 004 makes the key per organization |
| 3 | A unit id of another product in the units list is silently skipped (`WHERE id=? AND product_id=?`) | 422 "That selling unit was not found." | Visible error instead of a silent no-op |
| 4 | Unknown or foreign unit in the conversion → flash message | 404 "That selling unit was not found." | API convention; another organization's unit stays invisible |
| 5 | Product and customer updates do not lock the row | `FOR UPDATE` on the row inside the transaction | CLAUDE.md §9 (one workflow = one transaction with locks); same results |

## 4. Tests [V]

| Suite | Result |
|---|---|
| `php artisan test` (PHP 8.4.28, `umucyo_laravel_test`) | **109 passed, 1 skipped**, 1,768 assertions (B3: 92 + 1 skipped). The skip is the known artifact-table skip |
| New `MasterData/MasterDataParityTest` (1) | 46 steps + 7 tables identical to legacy (above) |
| New `MasterData/MasterDataRolesTest` (3) | 11 endpoints × 4 roles allowed/denied exactly as legacy; 401 without a session; a cashier cannot set the credit limit, status or toggle |
| New `MasterData/MasterDataTenancyTest` (4) | **Cross-tenant:** A cannot read, update or toggle any of B's categories, products, suppliers (including history), customers or units (404, also with invalid bodies); lists and price history show nothing of B; B unchanged; B's category and unit ids cannot be linked from A (422); `organization_id` in body, query or header is ignored; an organization switch changes the data and the role |
| New `MasterData/MasterDataApiTest` (9) | Global code sequence across organizations; units created in one go; **a failed update changes nothing** (rollback after a DB unique error); update never touches stock/avg_cost/code; `price_change` audit text; conversion history newest first, reason cut to 255, **price history append-only**; conversion validation; list filters and paging; supplier totals; the deliberate differences 1 and 2 |
| Updated `Auth/RoleMatrixTest` | Includes `customers.credit` (manager) |
| Pint | passed (formatting fixed in 3 new files) [V] |
| Leftovers in `umucyo_laravel_test` | 0 rows in categories, products, units, history, suppliers, customers, audit_logs, users, organizations [V] |
| Legacy suites, `umucyo_live1011_test`, PHP 8.2.12 **and** 8.4.28 | cross-tenant **36/37** (known C5, unchanged), reference **92/92**, login **15/15**, acceptance **31/31**, render clean [V]. The report fingerprint was regenerated with only the timestamp changed, then restored to HEAD |
| Lint / path check | only the pre-existing `tests/_test_head3.php` error / passed [V] |
| **Real `bar_management_db`** | 1,138 rows, column MD5 `977df49d…`, 31 tables, 76 FKs, no Laravel tables: **unchanged** [V] |
| 10.4 fallback | last update 2026-11-27 22:44:39: **unchanged** [V] |

**Test data note:** each legacy reference run adds one fresh "Parity Org" with 4 users and
its master data to the disposable `umucyo_live1011_test`. This is the same practice as
`legacy_reference_test.php`. Five runs were made today: organizations 39 to 43, slug
`parity-*` [V]. Nothing was deleted.

## 5. Not done / open

- **Customer statement** (debts, repayments, ledger) is **not ported**. It belongs with debts
  in B6. **Legacy defect found [C]:** `customer_statement`
  (`customer_controller.php:96-131`) loops over the *paged result array*
  (`success`/`error`/`data`/`total`) instead of `['data']`. The ledger and the credit-sales
  table are therefore built from the wrong values. Parity cannot be measured until the
  intended behaviour is confirmed: **owner decision before B6**. The legacy file was not
  changed.
- "Other / New…" inline creation (`resolve_or_create_supplier` / `resolve_or_create_customer`)
  belongs to the purchase and POS/tab forms. It moves with B5 and B7.
- Lookup lists for the POS (active products with units, active customers) come with B7/B10
  (sync snapshot).
- Supplier history (`/suppliers/{id}/history`) is built and tested with zero purchases
  only. Purchases arrive in B5, where its totals get a parity check against legacy.
- Known legacy race kept: two simultaneous creates can compute the same code. The UNIQUE
  key rejects the second one, so no duplicate is stored.
- Still open from before: push of `05d29fc` + `e88d14e`; the `umucyo_b3_restorecheck_test`
  and artifact `migrations` table clean-up; MariaDB 10.11 as a Windows service.

## 6. Files

- **New in `platform/`:**
  - `app/Actions/Inventory/{CreateProduct,UpdateProduct,UpdateUnitConversion,ProductErrors}.php`;
  - `app/Actions/Customers/SaveCustomer.php`;
  - `app/Http/Controllers/Catalog/{CategoryController,ProductController,ProductUnitController,SupplierController,PerPage}.php`;
  - `app/Http/Controllers/Customers/CustomerController.php`;
  - `app/Http/Requests/Catalog/{CategoryRequest,ProductRequest,SupplierRequest,UnitConversionRequest}.php`;
  - `app/Http/Requests/Customers/CustomerRequest.php`;
  - `app/Http/Requests/Concerns/FindsRouteRecord.php`;
  - `app/Http/Resources/MasterDataResource.php`;
  - `app/Policies/{Category,Product,Supplier,Customer,ProductUnit}Policy.php`;
  - `app/Policies/Concerns/{CatalogPolicy,ChecksAbility}.php`;
  - `app/Support/Catalog/{LegacyCodes,DatabaseErrors}.php`;
  - `tests/Feature/MasterData/*` (5 files).
- **Changed in `platform/`:**
  - `routes/api.php`;
  - `app/Support/Auth/Abilities.php` (`customers.credit`);
  - `tests/Feature/Auth/RoleMatrixTest.php`;
  - `README.md`.
- **New at the repository root:**
  - `tests/legacy_master_data_reference.php`;
  - `tests/parity/{master_data_scenario.json,master_data_snapshot.php,legacy_action_runner.php}`;
  - `tests/reference/legacy_master_data_fingerprint.json`.
- **Docs:**
  - this report;
  - `PROJECT_STATUS.md`;
  - `CLAUDE.md` §2;
  - `docs/migration/FEATURE_PARITY_MATRIX.md`;
  - `docs/reports/B2_B12_EXECUTION_MAP.md`;
  - `docs/reports/HANDOFF_FOR_NEXT_PROMPT_2026-12-04.md`.

## 7. Owner decisions / approvals now required

1. **Commit B4** (no push unless asked).
2. **B5 start** (inventory & purchasing, WAC). The map notes the W8 cash-payment dependency
   on the B6 `CashLedger`.
3. **Before B6:** the intended customer-statement behaviour (legacy defect, §5).
4. Still pending: push B2 + B3 (+ B4); optional clean-ups.
