# B5 – Inventory & purchasing: report

**Date:** 2026-12-04.

**Branch:** `phase-4-b1-laravel-foundation`, HEAD `e88d14e` (B3). B4 and B5 are both
**uncommitted**. `master` is untouched at `5bdf5ce`.

> **Update (2026-12-04):** accepted by the owner, then committed on owner approval as B4
> `eaee0ca` and B5 `f41394c` (two commits, not pushed). §21 describes the state before the commits.

**Labels:** [V] = verified by a command or test this session; [D] = decision or design;
[A] = assumption.

**Scope delivered:** stock adjustments and movements; purchases saved as pending, confirmed
(stock in, WAC) and cancelled (stock and WAC reversed).

**Payments to suppliers are not in B5.** They are deferred to the start of B6, on top of the
real `CashLedger` (§5). No database change was made. Laravel stays non-user-facing, and the
legacy app stays the only writer.

## 1. Legacy code inspected [V]

| Area | Files (all read in full for the B5 paths) |
|---|---|
| Stock | `app/Controllers/stock_controller.php`, `app/Services/stock_service.php`, `app/Models/stock_model.php` (protected, read only), `app/validators/stock_validator.php`, `app/Views/stock/{adjust,adjustments}.php` |
| Purchases | `app/Controllers/purchase_controller.php`, `app/Services/purchase_service.php`, `app/Models/purchase_model.php`, `app/validators/purchase_validator.php`, `app/Views/purchases/create.php` |
| Shared | `app/Services/supplier_service.php` (`resolve_or_create_supplier`), `app/Models/supplier_model.php` (`find_supplier*`, `get_supplier_summary`), `app/validators/supplier_validator.php` (`validate_cancel_reason`, `validate_payment_amount`), `app/Models/product_model.php` (`get_active_products`, `get_units_for_products`), `app/Models/sale_model.php` (`update_product_stock`), `app/Helpers/app_helper.php` (`post_text`, `post_int`, `is_valid_date`, `payment_methods`), `route.php` |
| Cash, for the W8 dependency | `record_purchase_payment()`: `get_open_cash_session`, `get_cash_summary`, `record_cash_transaction` |

## 2. Existing business workflows [V]

### W4 – Stock adjustment

**Request checks** (`stock_validator.php`):
- the quantity must be digits and at least 1;
- a product must be chosen.

**Service checks, one message at a time, in this order:**
1. the type and direction: damaged, expired and missing decrease; returned increases; a
   correction needs an explicit direction;
2. the reason, 3–255 characters;
3. the quantity, 1 to 1,000,000.

**Then, in one transaction:**
1. the unit must belong to the product;
2. the product row is locked (`FOR UPDATE`);
3. base quantity = quantity × factor;
4. stock may never go below zero;
5. the product stock is updated, and a `stock_adjustments` row is written;
6. a `stock_movements` row records the type, ± base quantity, the balance, `unit_cost` =
   current `avg_cost` and the reference `adjustment`/id;
7. the audit row is `stock_adjustment`.

### W5 – Purchase saved as pending

All of `purchase_collect_input()`'s errors are collected together:
- the supplier must exist and be active. It can also be typed in ("Other / new supplier…"),
  and a name that already exists is reused, case-insensitively;
- the date must be valid and not in the future;
- notes are at most 255 characters;
- the payment method must be valid;
- for each line: an active product, a unit of that product, a quantity of 1–100,000 and a cost
  from 0 to 10⁸;
- at least one line is required;
- the amount paid must be between 0 and the total.

The figures:
- each line: base quantity = quantity × factor;
- `cost_per_base_unit` = round(cost / factor, 4);
- line total = round(quantity × cost, 2);
- `unit_cost` = the cost to 2 decimals.

The reference is `PUR-YYYYMMDD-NNNN`: a global counter that restarts every day, with 3 attempts
on a duplicate. The purchase is saved pending, with `amount_paid` 0 and balance = total. Stock is
not touched. The audit row is `purchase_create`, with "{ref} total {total}".

### W6 – Confirm

- The purchase must be pending.
- Each line is processed in item-id ASC order, with the product locked:
  - stock is increased;
  - `avg_cost` = round(((oldQty·oldAvg)+(addQty·cost))/newQty, 4);
  - `purchase_price` = round(cost per base unit, 2);
  - a `purchase` movement is written with the reason "Purchase {ref} received".
- The purchase is then set to confirmed, by the user, at `NOW()`. The audit row is
  `purchase_confirm`.

### W7 – Cancel

- The reason must be 3–255 characters.
- A purchase that is already cancelled is refused.
- If the purchase was confirmed, each line is processed in item-id **DESC** order, with the
  product locked:
  - if less stock remains than the line added, the cancel is refused with the guard message;
  - otherwise stock is reduced, and `avg_cost` = round(max(0, (qty·avg − removed·cost)/newQty), 4),
    or kept when newQty = 0;
  - a `purchase_cancel` movement is written with the reason "Purchase {ref} cancelled: {reason}".
- A pending purchase is cancelled without any stock change.
- The status becomes cancelled, with the user, the time and the reason. The audit row is
  `purchase_cancel`.
- Payments already made are not reversed.

### W8 – Pay

`record_purchase_payment()`:
- the amount must be greater than 0;
- paid + amount must not exceed the total;
- **cash** needs an open cash session with enough expected cash, and writes a
  `cash_transactions` row (`supplier_payment`/out);
- the audit row is `supplier_payment`.

It is called by `pay_purchase()` **and by `create_purchase()` when an amount is paid at
creation**.

## 3. Endpoint list (proposed = implemented) [V]

All endpoints run behind `auth:sanctum` + `tenant`. The role middleware runs before validation.
An unknown id, or one from another organization, answers 404.

| Method + path | Ability | Legacy |
|---|---|---|
| `GET /api/v1/stock/movements` (`product`, `type`, `from`, `to`, `per_page`) | `stock.manage` | `stock_index` |
| `GET /api/v1/stock/adjustments` (`type`, `from`, `to`) | `stock.manage` | `stock_adjustments` |
| `POST /api/v1/stock/adjustments` | `stock.manage` | `stock_store` |
| `GET /api/v1/purchases` (`q`, `supplier`, `status`, `from`, `to`) | `purchases.manage` | `purchase_index` |
| `POST /api/v1/purchases` | `purchases.manage` | `purchase_store` |
| `GET /api/v1/purchases/{id}` (with lines) | `purchases.manage` | `purchase_show` |
| `POST /api/v1/purchases/{id}/confirm` | `purchases.manage` | `purchase_confirm` |
| `POST /api/v1/purchases/{id}/cancel` | `purchases.manage` | `purchase_cancel` |

There are **8 routes**; the API now has 39 routes in total. `purchase/pay` is not ported (§5).
No ability was added or changed: `stock.manage` and `purchases.manage` have existed since B3.

**Deliberate differences from legacy [D]**, all of them safer. None changes a stock or money
figure:

1. **`stock_adjustments.direction` records the direction actually applied.** Legacy stores the
   posted field (default `decrease`), so a "returned" row can say `decrease` while stock went up.
2. **A supplier typed on the purchase form is created inside the purchase transaction**, and
   only if the purchase is saved. Legacy creates it before validating the lines and keeps it
   even when the purchase fails.
3. **Confirm and cancel lock the purchase row first** (`FOR UPDATE`). Legacy reads it without a
   lock, so two simultaneous confirms could both add the stock. The products are then locked in
   the legacy order.
4. **An `amount_paid` above 0 is refused until B6** (§5).
5. **An unknown or foreign purchase id answers 404** instead of a "Purchase not found." flash.
   This follows the B4 rule.
6. **The adjustment unit lookup is scoped to the organization.** Legacy's `find_unit_of_product`
   is not. A foreign product therefore gets "Choose a valid unit for this product.", where legacy
   says "Product not found.". Neither reveals the other organization's data.
7. **No 1,000-product limit.** Legacy `get_active_products()` loads at most 1,000 active
   products for the purchase form, so the 1,001st would be refused. Laravel has no such limit.

## 4. Parity scenario: design and results [V]

**The harness follows the B4 pattern.** Its files:
- `tests/parity/inventory_purchasing_scenario.json` (48 steps, 4 roles);
- `tests/legacy_inventory_purchasing_reference.php` runs the **real legacy controllers**, one
  child process per action (`tests/parity/legacy_action_runner.php`), in a fresh organization on
  `umucyo_live1011_test`;
- `tests/reference/legacy_inventory_purchasing_fingerprint.json` holds the reference;
- `platform/tests/Feature/Purchasing/InventoryPurchasingParityTest.php` replays the scenario
  through `/api/v1`, with real session logins.

**What the scenario covers:**
- Set-up through the B4 endpoints: products with crate ×24 and pack ×12, an inactive product,
  and active and inactive suppliers.
- Purchases:
  - multi-unit lines;
  - repeating-decimal costs (5000/12 → 416.6667; 1000.333; 4999.995 → line total 14999.99);
  - confirm, and confirm again;
  - cancel of a pending purchase and of a confirmed one (the WAC is reversed);
  - the cancel guard after a stock adjustment;
  - cancel again, and a bad reason;
  - an 11-error validation step (date, notes, method, inactive supplier, inactive product, a
    foreign unit, quantity and cost errors, an empty line, a negative amount);
  - a future date with no lines;
  - amount paid above the total;
  - a typed supplier (too short, new, existing but inactive);
  - the role refusals.
- Adjustments:
  - all 5 types and both correction directions;
  - the below-zero refusal, for a crate and for a single can;
  - wrong unit, unknown type, short reason, bad quantity, an over-limit quantity, and the
    cashier's refusal.

**The comparison covers:**
- every step's outcome (accepted / rejected with the same message set / forbidden);
- the end state of 7 tables: `products` (stock, `avg_cost`, `purchase_price`, status),
  `suppliers`, `purchases`, `purchase_items`, `stock_adjustments`, `stock_movements` and the
  audit trail;
- each supplier's history (§13).

**Results:**
- **48/48 steps, 7/7 tables and 3/3 supplier histories are identical** (1 test, 81 assertions).
- The legacy reference is **identical on PHP 8.2.12 and 8.4.28** (steps, snapshot and history
  compared).
- The fingerprint kept is the PHP 8.2 one.

**Legacy crash workaround.** Two legacy actions crash (§18, known issues 1 and 2). For those
modules only, the reference runner **preloads the file the controller forgets to include**:
`sale_model.php` for stock, `supplier_validator.php` for purchases. The runner accepts only paths
under `app/Models` and `app/validators`. The reference therefore measures the intended legacy
behaviour, the same service functions the legacy acceptance tests call. Without the preload,
those steps end in a fatal error with nothing saved.

## 5. CashLedger dependency decision [D]

**The dependency, verified:** `record_purchase_payment()` is called from `pay_purchase()` **and**
from `create_purchase()` (amount paid at creation). For cash it needs the cash session, the
expected-cash summary and a `cash_transactions` row, all of which belong to B6.

**Decision: the owner's preferred boundary.**
- B5 contains no money movement and no CashLedger, temporary or otherwise.
- `PayPurchase` and the amount paid at creation are deferred, **for every method**, to the start
  of B6. The supplier payment rules and audit wording are then written once, on the real
  `CashLedger`.
- In B5, `POST /purchases` still validates `amount_paid` and `payment_method` with the legacy
  messages. An amount above 0 is then refused (422, `PurchaseInput::PAYMENT_DEFERRED`).
- No legacy behaviour is lost: Laravel is not user-facing.

**Owner confirmation item.** Mobile money and bank payments do not need the cash tables and could
have been included. They were deferred so that the payment code is written once.

**Implementation sequence for B6:**
1. `CashLedger` (open session, summary, `record`);
2. `PayPurchase` (W8);
3. accept `amount_paid` > 0 in `CreatePurchase`, which calls the same code inside its
   transaction, as legacy does;
4. parity steps for payments, the limits and "not enough cash".

## 6. Files created and modified (B5 only) [V]

**Created in `platform/`:**
- `app/Services/{Money,CostingService,StockLedger}.php`
- `app/Actions/Inventory/AdjustStock.php`
- `app/Actions/Purchasing/{CreatePurchase,ConfirmPurchase,CancelPurchase,LocksPurchase}.php`
- `app/Support/Purchasing/PurchaseInput.php`
- `app/Http/Controllers/Inventory/StockController.php`
- `app/Http/Controllers/Purchasing/PurchaseController.php`
- `app/Http/Requests/Inventory/StockAdjustmentRequest.php`
- `app/Http/Requests/Purchasing/{PurchaseRequest,CancelPurchaseRequest}.php`
- `app/Http/Resources/RowResource.php`
- `app/Policies/{PurchasePolicy,StockAdjustmentPolicy,StockMovementPolicy}.php`
- `tests/Feature/Purchasing/{PurchasingFixtures,InventoryPurchasingParityTest,InventoryPurchasingApiTest,InventoryPurchasingRolesTest,InventoryPurchasingTenancyTest}.php`
- `tests/Unit/MoneyAndCostingTest.php`

**Modified in `platform/`:** `routes/api.php` (the B5 block), `README.md`.

**Created at the repository root:**
- `tests/legacy_inventory_purchasing_reference.php`
- `tests/legacy_costing_vectors.php`
- `tests/parity/inventory_purchasing_scenario.json`
- `tests/parity/inventory_purchasing_snapshot.php`
- `tests/reference/legacy_inventory_purchasing_fingerprint.json`
- `tests/reference/legacy_costing_vectors.json`

**Modified at the root:** `tests/parity/legacy_action_runner.php`, a B4 file that gains the
whitelisted `preload` option. B4 parity still passes.

**Docs:**
- created: `docs/reports/B5_DESIGN_PROPOSAL.md` and this report;
- updated: `PROJECT_STATUS.md`, `CLAUDE.md` §2, `docs/migration/FEATURE_PARITY_MATRIX.md`,
  `docs/reports/B2_B12_EXECUTION_MAP.md`, `docs/reports/HANDOFF_FOR_NEXT_PROMPT_2026-12-04.md`,
  `docs/architecture/BUSINESS_LOGIC_CATALOG.md` (§4 "Found in B5").

**Not touched:**
- the legacy application code;
- the six protected files (`git diff HEAD` is empty for them [V]);
- every database schema;
- `master`.

## 7. Stock adjustment implementation [V]

- **`StockAdjustmentRequest`** reads the fields like `post_text`/`post_int`:
  - values are trimmed;
  - JSON numbers are read as text;
  - a field sent empty reads as `''`, a missing direction as `decrease`.

  It applies the two legacy format checks.
- **`AdjustStock`** applies the service checks in the legacy order, one message at a time. It
  then runs one transaction: the unit, scoped to the organization; the product locked through
  `StockLedger::lock`; the below-zero guard with the legacy message; the `StockAdjustment` row;
  `StockLedger::move` (product UPDATE plus the movement with its balance and `avg_cost`); the
  `stock_adjustment` audit with the legacy wording.
- **`StockLedger` is the only writer of stock.** It refuses a negative balance as a final
  guard. The B2 append-only guards on `StockMovement` and `StockAdjustment` stay in force; a
  test proves that update and delete are refused.

## 8. Purchase implementation [V]

- **`PurchaseInput`** reproduces `purchase_collect_input()` and the purchase validators, with
  the same order and every message collected.
  - Lines arrive as `items: [{product_id, unit_id, quantity, unit_cost}]`; legacy uses parallel
    arrays. Empty lines are skipped.
  - All lookups go through tenant-scoped models.
- **`CreatePurchase`** runs one transaction: the optional typed supplier (code from the global
  `SUP-` sequence, audit "(added from the purchase form)"), the purchase, its lines and the
  `purchase_create` audit. It retries up to 3 times when the `reference_no` is a duplicate.
- **`ConfirmPurchase`** and **`CancelPurchase`** lock the purchase, then the products in item-id
  ASC (confirm) or DESC (cancel) order. A test asserts this sequence from the SQL log. They write
  the movements through `StockLedger` and set the status columns with the database `NOW()`.
- **Atomic rollback.** A test checks a cancel that reverses line 2 and then fails the guard on
  line 1: line 2's stock and cost are restored, and no movement remains.
- **Duplicate submissions.** A second confirm is refused and adds no stock (tested). Cancel of a
  cancelled purchase is refused.

## 9. Unit conversion behaviour [V]

- Stock is always in the base unit.
- A line in a crate or pack is multiplied by `product_units.conversion_factor`; for example
  1 crate ×24 = 24 bottles.
- Adjustments in a crate remove or add `quantity × factor`, and the below-zero message quotes the
  base quantity ("Cannot remove 24 bottle(s)…").
- The unit must belong to the product (organization-scoped). Otherwise: "Choose a valid unit for
  this product." for adjustments, and "Line N: choose a valid unit for this product." for
  purchases.
- The parity scenario covers crate, pack, base unit and a unit taken from another product.

## 10. WAC calculations [V]

**How Laravel calculates:**
- `Money` does bcmath decimal arithmetic on strings, with no floats, rounding half away from
  zero.
- `CostingService` implements the legacy formulas at the legacy rounding points:
  - 4 decimals for `avg_cost` and the cost per base unit;
  - 2 decimals for line totals and `purchase_price`.

**Evidence:**
- **Parity:**
  - 416.6667 (5000/12);
  - 1109.1333 ((48·1125 + 7·1000.333)/55);
  - 5333.3300;
  - the reversal 1165.4800 → 1109.1333.

  All are identical to legacy.
- **Vectors:** `tests/legacy_costing_vectors.php` recorded 6,000 results of the legacy float code
  on **PHP 8.2.12**: 1,500 each of receipt average, reversal average, per-base cost and line
  total. `MoneyAndCostingTest` finds **0 differences in 6,000**.
- **The PHP version matters.** In a 200,000-case scan (scratch script, not committed):
  - **PHP 8.2** legacy float code vs exact: receipt 0, per-base 0, line totals 0 and **9
    reversals**, each off by 0.0001 (float subtraction error in legacy);
  - **PHP 8.4** legacy float code vs exact: receipt 18, reversal 125, per-base 676/424, line
    totals (3-decimal costs) 2,391. PHP 8.4 removed `round()` pre-rounding, so **the legacy app
    itself computes differently on PHP 8.4** for these edge values (§19).

## 11. Cancellation behaviour [V]

- A pending purchase becomes cancelled with no stock movement.
- A confirmed purchase is reversed line by line, newest line first. The guard message is
  identical to legacy.
- The average cost is reversed with `max(0, …)`. When the remaining stock is 0, the average is
  kept: parity shows Fanta at 0 bottles keeping 750.0000.
- `cancel_reason`, `cancelled_by` and `cancelled_at` are stored.
- Payments are not reversed (none exist in B5).

## 12. Payment behaviour

Not included (§5). There is no `pay` route (a test asserts 404). `amount_paid` > 0 at creation
is refused, and nothing is written for any method; this is tested.

## 13. Supplier-history verification [V]

The B4 endpoint `GET /api/v1/suppliers/{id}/history` was compared with legacy
`get_supplier_summary` + `search_purchases`, after real purchases (pending, confirmed,
cancelled):

| Supplier | Purchases (non-cancelled) | Total bought | Paid | Outstanding |
|---|---|---|---|---|
| Bralirwa | 3 | 93002.32 | 0.00 | 93002.32 |
| New Farm (typed on the form) | 0 | 0.00 | 0.00 | 0.00 |
| Closed Ltd | 0 | 0.00 | 0.00 | 0.00 |

The lists are also identical: order (date, then id, newest first), totals, balances and statuses,
including cancelled purchases.

## 14. Database safety evidence [V]

- **Real `bar_management_db`:**
  - 1,138 rows;
  - column MD5 `977df49d798ed128e30dc9f0361e4004`;
  - 31 tables, 76 FKs;
  - no `migrations`, `organization_user`, `platform_admins`, `sessions` or
    `personal_access_tokens` table.

  It is **unchanged**. The only reads were two `COUNT(*)` queries (0 adjustments, 0 purchases).
- **`umucyo_laravel_test`:** 0 leftover rows (every Laravel test runs in a transaction).
- **MariaDB 10.4 fallback (3306):** last update 2026-11-27 22:44:39, **untouched**.
- **`umucyo_live1011_test`:** the legacy reference runs added the disposable organizations
  50–53. Organization 50 is from the first run, where the stock and cancel steps crashed and
  rolled back.
- No migration, schema change, seeder or `DROP`/`TRUNCATE`.
- `tests/reference/legacy_report_fingerprint.json` was restored to its committed content after
  the reference run rewrote its timestamp.

## 15. Laravel test results [V]

`php artisan test` (PHP 8.4.28, `umucyo_laravel_test`): **125 passed, 1 skipped (known), 2,078
assertions.** The suite was 109 + 1 after B4. New tests:

| Test | Result |
|---|---|
| `InventoryPurchasingParityTest` | 1 passed (81 assertions) |
| `InventoryPurchasingApiTest` | 8 passed: payment boundary, pending/confirm/double confirm, rollback, lock order, returned direction, typed supplier, read filters, append-only |
| `InventoryPurchasingRolesTest` | 3 passed: cashier 403 on all 8 routes before validation; owner, manager and stock manager allowed; guests 401 |
| `InventoryPurchasingTenancyTest` | 2 passed (§17) |
| `MoneyAndCostingTest` | 2 passed: rounding cases; 6,000 PHP 8.2 vectors |
| `MasterDataParityTest` (B4) | still passes (46/46) |

Pint: passed.

## 16. Legacy regression results [V]

Run against `umucyo_live1011_test` on 3307:

| Suite | PHP 8.2.12 | PHP 8.4.28 |
|---|---|---|
| `scripts/lint.php` | 132 OK + the pre-existing `tests/_test_head3.php` parse error | same |
| `verify-case-sensitive-paths.php` | passed | passed |
| `cross_tenant_test.php` | 36/37 (known C5) | 36/37 (known C5) |
| `legacy_reference_test.php` | 92/92 | 92/92 |
| `console_login_test.php` | 15/15 | 15/15 |
| `acceptance.php` | 31/31 | 31/31 |
| `render.php` | all screens clean | all screens clean |

## 17. Cross-tenant results [V]

Organization A cannot:
- read, confirm or cancel organization B's purchases (404, including with an invalid body);
- see B's rows in any list or filter (purchases, movements, adjustments, `?product=`,
  `?supplier=`);
- adjust B's product, or use B's unit on its own product (422, nothing written);
- buy from B's supplier ("Choose an active supplier.");
- buy B's product ("Line 1: choose an active product.");
- use B's unit on a line.

An `organization_id` in the request body is ignored. A typed supplier name equal to B's supplier
creates A's own supplier and never links to B's. B's stock and cost are unchanged.

## 18. Known issues

1. **Legacy defect: stock adjustments crash** (since v2.2, `f1d0961`). `stock_controller.php`
   does not load `sale_model.php`, so `update_product_stock()` is undefined. Every manual
   adjustment ends in a fatal error, rolled back. The live DB has 0 adjustments. **The fix is
   one `require_once` line in a non-protected file (owner decision).**
2. **Legacy defect: purchase cancel crashes.** `purchase_controller.php` does not load
   `supplier_validator.php`, so `validate_cancel_reason()` is undefined. **The fix is one
   `require_once` line (owner decision).**
3. **Legacy quirks kept for parity:**
   - the line total uses the unrounded cost, so a 3-decimal cost gives total ≠ quantity × the
     stored `unit_cost` (e.g. 7 × 1000.333 → 7002.33 while `unit_cost` = 1000.33);
   - the reference counter is global and daily;
   - `purchase_price` becomes the per-base cost;
   - cancellation does not reverse payments.
4. **The legacy differences listed in §3**: the direction field, the typed supplier outside the
   transaction, no purchase lock, the 1,000-product limit.
5. **Carried forward to B6: the customer statement (owner decision required).**
   `customer_controller.php:96-131` loops over the paged result array instead of its rows, so
   the statement's ledger and credit-sales table are wrong. It was not ported in B4 and was not
   fixed. The intended behaviour must be decided by the owner before B6 (debts/payments). It was
   not invented here.

## 19. Remaining risks

- **PHP 8.4 rounding.** The legacy app is also served by PHP 8.4 on port 8080. There, float
  `round()` gives different 4-decimal averages and per-base costs than PHP 8.2 on edge values
  (§10). Laravel equals PHP 8.2. **Recommendation:** keep PHP 8.2 (port 80) as the only legacy
  writer until cutover, or accept the edge differences.
- **9 in 200,000 reversal averages** differ by 0.0001 from the PHP 8.2 float result. This is
  float error in legacy; Laravel's result is the exact one.
- **The reference sequence is global.** `PUR-YYYYMMDD-NNNN` (and `SUP-`) are computed from all
  organizations while the global UNIQUE keys exist. This is legacy behaviour; migration 004 is
  pending.
- **B7 dependency.** POS sales will use `StockLedger` and `CostingService` (frozen `unit_cost` =
  `avg_cost`); B7 must reuse them, not re-implement them.
- **[A] The two legacy crashes** were reproduced through the controllers exactly as `route.php`
  calls them. They were not reproduced through Apache on the real database, which was not used.

## 20. B5 acceptance matrix [V]

| `FEATURE_PARITY_MATRIX` row | Required | Status |
|---|---|---|
| **Stock adjustments & movements** | never negative, balance, parity | **Parity verified** (B5, API on copies, not switched). Legacy crash is known issue 1. |
| **Purchases** | weighted average, cancel guard, payment limits, parity on fixtures | **Parity verified for save, confirm and cancel**, the WAC (4 decimals; 6,000 vectors) and the cancel guard. **Payment limits (W8) are pending B6** by the agreed boundary. Legacy cancel crash is known issue 2. |
| Suppliers (history) | history with real purchases | **Verified** (§13) |

**B5 meets its acceptance criteria within the agreed scope. Accepted by the owner on 2026-12-04 ("Accept B5").** Supplier payment (W8) is the open
part and moves to B6.

## 21. Git status and branch [V]

- **Branch:** `phase-4-b1-laravel-foundation`, HEAD `e88d14e`.
- **`master`:** `5bdf5ce`, untouched.
- B4 and B5 are both uncommitted. **Nothing was committed, pushed, merged or deployed.**
- **Modified (tracked):**
  - B4: `CLAUDE.md`, `PROJECT_STATUS.md`, `platform/README.md`,
    `platform/app/Support/Auth/Abilities.php`, `platform/tests/Feature/Auth/RoleMatrixTest.php`;
  - shared B4/B5: `platform/routes/api.php`, `docs/migration/FEATURE_PARITY_MATRIX.md`,
    `docs/reports/B2_B12_EXECUTION_MAP.md`, `docs/reports/HANDOFF_FOR_NEXT_PROMPT_2026-12-04.md`;
  - B5: `docs/architecture/BUSINESS_LOGIC_CATALOG.md`.
- **Untracked:** the B4 files (B4 report §6), plus the B5 files in §6.

### Prepared B4 commit summary (NOT committed)

B4 and B5 share files: `routes/api.php`, `legacy_action_runner.php` (B5 added `preload`), the
README and the status docs. A B4-only commit therefore needs hunk-level staging.

**Recommended:** one commit per phase, in order:
1. **B4:** the B4 files plus the B4 hunks of the shared files.
2. **B5:** the rest.

Or a single combined commit, if the owner prefers.

Suggested B4 message:

```
B4: master data API (categories, products + units, unit conversion, suppliers, customers)

23 endpoints under /api/v1 with Policies, Form Requests (legacy messages),
Actions in one transaction with FOR UPDATE, legacy audit wording and global
PRD/SUP/CUS sequences. Parity harness against the real legacy controllers:
46/46 steps, 7/7 tables. Laravel 109 passed / 1 skipped; legacy suites unchanged.
No database change.
```
