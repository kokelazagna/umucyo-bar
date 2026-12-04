# B7 – Sales: implementation report

**Date:** 2026-12-04. **Status:** built and tested on the copies, **waiting for owner
review**. Nothing is committed or pushed.

**Decisions:** D-028 (P-027 … P-031), from `B7_SALES_DESIGN_PROPOSAL.md`.

**Labels:**
- **[V]** verified by a test run or a query on 2026-12-04.
- **[A]** assumption.

## 1. Summary

- **4 endpoints** under `/api/v1`: checkout, history, detail/receipt, cancel.
- **Reuse:** B5 `StockLedger` and B6 `CashLedger`, with no second ledger.
- **Parity with the real legacy controllers [V]:**
  - **56/56 steps** and **13/13 end-state tables**;
  - legacy PHP 8.2 and PHP 8.4 give the same reference.
- **Concurrency, with real parallel processes [V]:**
  - 4 simultaneous checkouts with one key → 1 sale, 3 × 409;
  - two carts locking in opposite order → both succeed;
  - 4 simultaneous cancels → 1 reversal.
  - A negative control without the sale lock gave 4 reversals, so the test does
    detect the race.
- **Laravel tests [V]:** 153 passed, 2 skipped (the known B1 skip, plus the on-demand
  concurrency test).
- **Legacy suites [V]:**
  - reference 92/92, acceptance 31/31, login 15/15;
  - cross-tenant 41 passed + the known C5 (3 new P-031 checks);
  - render clean.
- **Legacy fix P-031 (F1):** receipts now show their lines and payments.
- **Legacy finding F7:** cancelling a table bill crashed (§7). Fixed 2026-12-04 with the
  owner's approval (one `require_once` in `sale_controller.php`).
- **No schema change.** The real database is untouched.

## 2. Files

### Laravel (`platform/`), new

| File | Role |
|---|---|
| `app/Actions/Sales/CreateSale.php` | W9/W10 checkout: idempotency row, legacy checks in order, locks, writes, receipt retry |
| `app/Actions/Sales/CancelSale.php` | W11: sale lock first, debt reversal, restock at the frozen cost, table bill reopen, refund |
| `app/Support/Sales/ReceiptNumbers.php` | `REC-YYYYMMDD-NNNN`, global daily sequence (legacy `next_receipt_number`) |
| `app/Support/Sales/CheckoutInput.php` | The checkout as legacy reads it; request hash for P-027 |
| `app/Http/Requests/Sales/CheckoutRequest.php` | Controller-level checks of `pos_checkout`, in legacy order |
| `app/Http/Requests/Sales/CancelSaleRequest.php` | 404 before validation; reason 3–255 characters |
| `app/Http/Controllers/Sales/SaleController.php` | index, show (receipt), store, cancel |
| `app/Policies/SalePolicy.php` | `sales.view`, `pos.sell`, `sales.cancel`, plus the organization check |

### Laravel (`platform/`), modified

- **`app/Support/Auth/Abilities.php`:** adds two abilities.
  - `sales.discount` = manager (legacy `sale_service.php:28,39,153`);
  - `sales.view_cost` = manager (P-030).

  The owner passes both.
- **`routes/api.php`:** the 4 routes.
- **`tests/Feature/Auth/RoleMatrixTest.php`:** the two new abilities.

### Tests, new

- **Laravel:**
  - `platform/tests/Feature/Sales/{SalesFixtures, SalesApiTest, SalesRolesTest, SalesTenancyTest, SalesParityTest, SalesConcurrencyTest}.php`;
  - `platform/tests/Concurrency/sale_worker.php`.
- **Parity harness:**
  - `tests/parity/sales_scenario.json`;
  - `tests/parity/sales_snapshot.php`;
  - `tests/legacy_sales_reference.php`;
  - `tests/reference/legacy_sales_fingerprint.json` (PHP 8.2).
- **Runner extension:** `tests/parity/legacy_action_runner.php` gains a whitelisted
  `session.pos_token` and captures JSON bodies. Both changes are additive.

### Legacy (P-031)

- **`app/Models/sale_model.php`:** `get_sale_items` and `get_sale_payments` are now
  scoped through `sales.organization_id`.
- **`tests/cross_tenant_test.php`:** a sale-line and payment fixture for organization B,
  and 3 checks:
  - organization A sees none of B's lines;
  - organization A sees none of B's payments;
  - organization B sees its own lines and payments.

### Docs

- `DECISIONS.md`: D-028 and P-027 … P-031.
- `PROJECT_STATUS.md`, `CLAUDE.md` §2, `B2_B12_EXECUTION_MAP.md`,
  `FEATURE_PARITY_MATRIX.md`, `platform/README.md`.
- This report.

## 3. Endpoints

| Method and URI | Ability | Success | Errors |
|---|---|---|---|
| `POST /api/v1/sales` | `pos.sell` | 201 + sale detail | 401, 403, 409 (duplicate key), 422 (legacy messages) |
| `GET /api/v1/sales` | `sales.view` | 200, paged; `q`, `status`, `from`, `to` | 401, 403 |
| `GET /api/v1/sales/{sale}` | `sales.view` | 200: header with names, `items[]`, `payments[]` | 401, 403, 404 |
| `POST /api/v1/sales/{sale}/cancel` | `sales.cancel` | 200 + sale detail | 401, 403, 404, 422 |

**Checkout body:**
- `client_id`;
- `items[] {product_id, unit_id, quantity}`;
- `payments[] {method, amount, reference}`;
- `discount`;
- `customer_id` (an id, or `__other__` with `customer_other`);
- `override_limit`.

**Cost columns:** `unit_cost` and `cost_total` are returned only to owners and managers
(P-030).

## 4. Idempotency (P-027) [V]

**How it works:**
- The first statement of the checkout transaction inserts the `sync_log` row with
  `action_type = 'pos_checkout'` and the request hash. The existing global UNIQUE
  `uq_sync_client` then stops a second sale.
- A duplicate returns 409:
  - same organization and same request: the legacy message plus the original
    `sale_id` and `receipt_no`;
  - another cart with the same key: "This checkout key was already used for a different
    sale.";
  - another organization's key: the legacy message only.
- A failed checkout rolls its key back, so the same key can be retried (as legacy, whose
  token survives a failure).

**Evidence:**
- **API tests:** replay, a changed cart, retry after a 422, and nothing written by any
  duplicate.
- **Tenancy test:** a foreign key gets 409 with no data.
- **Parity:** the duplicate steps answer "conflict" on both sides (the reused-key
  message is not compared, by design S1).
- **Concurrency test:** 4 processes released at the same instant → exactly 1 sale, 1
  `sync_log` row, 1 stock deduction, 1 cash row; the three 409s carry the winning
  `sale_id`.

## 5. Parity [V]

**Scenario** (`tests/parity/sales_scenario.json`, 56 steps):
- **Setup:** products, a purchase that sets `avg_cost` to 833.3333, and customers.
- **Errors in legacy order:** all 22 legacy checkout errors (steps 9–30).
- **Successful sales:**
  - cash sale, split cash + mobile money + bank, crate line;
  - manager discount;
  - credit sale, and a manager override above the credit limit;
  - a typed "Other" customer, reused by name in any case;
  - a payment of 0 dropped; mobile money 1000.004 rounded.
- **Duplicates:** same key and cart; same key with a new cart; retry of a failed key.
- **Cancels:**
  - forbidden for a cashier;
  - short reason;
  - cash refund, then "already cancelled";
  - credit reversal;
  - refused for a credit sale with a repayment;
  - table bill (fixture) with session reopen;
  - split refund;
  - with the till closed: refused for a cash sale, accepted for a mobile-money sale.
- Then no checkout without a session.

**Tables compared (13):**
- `sales`, `sale_items`, `payments`, `stock_movements`, `products`;
- `cash_sessions`, `cash_transactions`;
- `customers`, `customer_debts`, `debt_payments`;
- `table_sessions`, `bar_tables`;
- `audit_logs`.

All 13 are identical to the last stored digit (frozen `unit_cost` 833.3333,
`cost_total` 1666.67 / 20000.00). `sync_log` is not compared: only Laravel writes it.

**Legacy runs:**
- **PHP 8.2** (the legacy writer, P-020) writes the fingerprint.
- **PHP 8.4:** steps and snapshot identical.

**Decimals (S7):** the legacy float formulas (`round(qty × price, 2)`,
`round(base × avg_cost, 2)`, total − discount) against exact half-up decimals, on
200,000 random vectors:
- PHP 8.2: **0 differences**;
- PHP 8.4: 357 `cost_total` differences, the known PHP 8.4 float rounding (P-020).

## 6. Tests [V]

| Suite | Result |
|---|---|
| `php artisan test` (PHP 8.4.28, `umucyo_laravel_test`) | **153 passed, 2 skipped**, 22,789 assertions (B6: 139 + 1) |
| `SalesApiTest` | 10 passed |
| `SalesParityTest` | 1 passed (56 steps, 13 tables) |
| `SalesRolesTest` | 2 passed (4 roles × 4 endpoints, cost visibility, role before validation, guests 401) |
| `SalesTenancyTest` | 1 passed |
| `SalesConcurrencyTest` (`RUN_CONCURRENCY=1`) | 1 passed; negative control without the sale lock **failed as expected** (4 reversals); lock restored |
| B4 / B5 / B6 parity (in the suite) | passed |
| `RoleMatrixTest` | passed (with the 2 new abilities) |
| `scripts/lint.php` (PHP 8.2) | all project files clean **except** `tests/_test_head3.php` (parse error; tracked since `8e816e3`, unchanged; pre-existing, not B7) |
| `verify-case-sensitive-paths.php` | passed |
| `cross_tenant_test.php` | 41 passed, 1 known C5, 0 new |
| `legacy_reference_test.php` | 92/92 (its report fingerprint timestamp was restored afterwards) |
| `console_login_test.php` | 15/15 |
| `acceptance.php` | 31/31 |
| `render.php` | all screens rendered cleanly |
| Pint | the B7 files formatted |
| `route:list --path=api/v1/sales` | 4 routes |

**`SalesApiTest` covers:**
- the split cash sale;
- the frozen cost, restocked at that cost after a later purchase;
- the credit sale and its reversal, refused once repaid;
- the credit limit and override;
- the duplicate key;
- the rollback, and key release on failure;
- the controller-level errors;
- the receipt detail and filters;
- cancel without a session;
- the "Other" customer, including no orphan when the sale fails.

**`SalesTenancyTest` covers:**
- a foreign sale gives 404 on detail and cancel (also before validation);
- foreign products, units and customers give the legacy 422 messages;
- a foreign key gives 409 with no data;
- `organization_id` in the body is ignored;
- refused requests write nothing.

## 7. Findings

| # | Finding | Status |
|---|---|---|
| F1 | Legacy receipts showed no lines and payments | **Fixed in legacy (P-031)**, tested |
| F2 | The legacy receipt-number retry never runs | Laravel retries (S5); legacy unchanged |
| F3 | The legacy POS token is a session value, not a database guarantee | Laravel uses P-027; legacy unchanged |
| F4 | Legacy can cancel the same sale twice at the same time | Laravel locks the sale (S2), proven by the negative control; legacy unchanged |
| F5 | Legacy keeps a typed customer when the sale fails | Laravel creates it inside the sale (S6) |
| F6 | Unchecked legacy writes in `create_sale` | Laravel throws on any failure |
| **F7 (new)** | **Cancelling a table bill from Sales crashes in legacy**: `cancel_sale` calls `reopen_table_session()` / `set_table_status()`, but `sale_controller.php` never loads `app/Models/table_model.php`. Log: "Call to undefined function reopen_table_session()"; the transaction rolls back, so the bill stays completed | **Fixed 2026-12-04 (owner: "Yes, fix F7").** `sale_controller.php` (not protected) now loads `table_model.php`, like P-019. The reference harness no longer preloads it: re-run on PHP 8.2 without the preload, the fingerprint is identical (56/56 steps, 13/13 tables; only the timestamp differed). Legacy suites after the fix: cross-tenant 41 + known C5, login 15/15, acceptance 31/31, reference 92/92, render clean, paths pass; lint only the pre-existing `_test_head3.php`. Laravel implements the same reopen (P-030) |

**Hazard found while testing:**
- A shell with `DB_DATABASE` exported (for the legacy suites) overrides phpunit's
  forced `DB_*` values. One parity run connected to `umucyo_live1011_test`, an allowed
  `_test` copy; it failed at once and its transaction rolled back (verified: no rows).
- Laravel tests must run without those variables, or in a fresh shell.
- **Recommendation:** make `TestCase` refuse any database other than
  `umucyo_laravel_test`.

## 8. Database safety [V]

- **Real `bar_management_db`, read-only queries only:**
  - 31 tables, 76 FKs;
  - no Laravel tables;
  - no parity organizations;
  - no `pos_checkout` rows.
- **Frozen MariaDB 10.4:** not touched.
- **`umucyo_live1011_test`** (disposable copy):
  - parity organizations 69–72 and 74, from the B7 reference runs;
  - 76–77 from `legacy_reference_test.php`.
- **`umucyo_laravel_test`:**
  - other tests run in transactions and leave nothing;
  - the 2 on-demand concurrency runs (the real one and the negative control) left 2
    test organizations (887, 888) with 3 sales each, by design. Sales are never
    deleted.
- **No migration, no schema change, no dual write.** Legacy stays the only production
  writer.

## 9. Git state

- **Branch:** `phase-4-b1-laravel-foundation`, HEAD `4b88a0e`.
- **Uncommitted:**
  - the B7 files of §2;
  - the legacy fix P-031 and its tests;
  - the docs;
  - `tests/reference/legacy_report_fingerprint.json` (line endings only).
- Nothing pushed.

**Suggested commits** (when approved):
1. Legacy P-031:
   - `app/Models/sale_model.php` and `tests/cross_tenant_test.php`.
2. B7:
   - the platform files and tests;
   - the parity harness and fingerprint;
   - the runner extension;
   - the docs.

## 10. Acceptance matrix

| Requirement | Evidence | Status |
|---|---|---|
| W9 checkout (stock, frozen cost, split, credit, receipt) | Parity 56/56 and 13/13; API tests | ✅ |
| W10 duplicate protection, also concurrent | API, tenancy and concurrency tests | ✅ |
| W11 cancel (refund, debt reversal, restock at the frozen cost, table bill, no double cancel) | Parity, API and concurrency tests | ✅ |
| Roles (4 × 4) and cross-tenant | Roles and tenancy tests | ✅ |
| Exact decimals | 200,000 vectors = legacy PHP 8.2 | ✅ |
| No schema change; real DB untouched | §8 | ✅ |
| Owner acceptance | "Accept B7", 2026-12-04 (`DECISIONS.md` D-029) | ✅ |

## 11. Owner decisions

1. ~~Accept B7.~~ Accepted 2026-12-04 (D-029).
2. ~~F7: add the one-line include in `sale_controller.php`.~~ Fixed 2026-12-04 (not committed yet).
3. ~~Commit B7 and P-031 (two commits).~~ Done: `c892fe0` (P-031), `cbc0132` (B7).
4. Push B2–B7 (O-12, still open).
5. Optional: harden `TestCase` against an exported `DB_DATABASE`.
