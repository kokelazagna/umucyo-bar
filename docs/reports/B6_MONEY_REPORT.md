# B6 – Money: report

**Date:** 2026-12-04. **Status:** built, tested and **accepted by the owner (2026-12-04,
"Accept B6", including M9)**. **Not committed, not pushed.** No B7, no frontend.

Approval: D-026 ("Approve as recommended"), recorded as P-019…P-026 in `DECISIONS.md`.
Design: `docs/reports/B6_MONEY_DESIGN_PROPOSAL.md`. Statement rule:
`docs/reports/B6_CUSTOMER_STATEMENT_DECISION.md`.

Labels: **[V]** verified by a run or by reading the code; **[D]** a decision or design.

## 1. Summary

- **15 new endpoints** under `/api/v1`, plus "amount paid now" on `POST /purchases`:
  - cash sessions;
  - deposits and owner withdrawals;
  - expenses;
  - customer debt payments, debt and payment lists, the statement;
  - supplier payments.
- **`CashLedger`** is the only writer of `cash_transactions`. Each movement type has a fixed
  direction. Every decision about cash in the drawer is taken with the session row locked.
  All amounts use exact decimals.
- **Parity with the real legacy controllers:** 60/60 steps and 9/9 end-state tables
  identical **[V]**. Legacy gives identical results on PHP 8.2 and PHP 8.4 **[V]**.
- **Laravel tests:** 139 passed, 1 known skip (B5: 125 + 1) **[V]**.
- **Legacy suites:** all pass **[V]**. Cross-tenant: 38 passed plus the 1 known C5 finding.
- **Three small approved legacy fixes** (P-019, P-025). None touches a protected file.
- **No schema change**, no migration, the real database untouched **[V]**.

## 2. Legacy changes (approved: P-019, P-025) [V]

| File | Change | Why |
|---|---|---|
| `app/Controllers/stock_controller.php` | `require_once` `app/Models/sale_model.php` | Stock adjustments crashed (`update_product_stock()` undefined) |
| `app/Controllers/purchase_controller.php` | `require_once` `app/validators/supplier_validator.php` | Purchase cancel crashed (`validate_cancel_reason()`); **found in B6: purchase pay crashed too** (`validate_payment_amount()`, same file) |
| `app/Models/expense_model.php` | new `expense_category_in_organization()` | Online expense form tenant gap |
| `app/Controllers/expense_controller.php` | another organization's category → `category_id = 0` → "Choose an expense category." | Same |
| `tests/cross_tenant_test.php` | 2 checks (foreign category refused, own accepted) | Cross-tenant test for the fix |
| `tests/legacy_inventory_purchasing_reference.php` | `preload` no longer needed | Proves the two crash fixes: B5 reference rerun is identical apart from its timestamp |

## 3. Endpoints [V]

All endpoints share these rules:
- Sanctum session + `tenant` middleware.
- `can:<ability>` runs before validation.
- An id from another organization (or unknown) gets **404**, checked before validation.
- Error messages are legacy word for word.

| Method, URI | Ability | Legacy |
|---|---|---|
| GET `/cash/sessions` | `cash.operate` | `cash/index` history |
| GET `/cash/sessions/current` | `cash.operate` | `cash/index` (open session + summary, or suggested opening) |
| POST `/cash/sessions` | `cash.operate` | `cash/open` |
| GET `/cash/sessions/{id}` | `cash.operate` | `cash/session` (summary + movements) |
| POST `/cash/sessions/{id}/close` | `cash.operate` | `cash/close` |
| POST `/cash/sessions/{id}/deposits` | `cash.deposit_withdraw` | `cash/deposit` |
| POST `/cash/sessions/{id}/withdrawals` | `cash.deposit_withdraw` | `cash/withdraw` |
| GET `/expenses`, GET `/expense-categories`, POST `/expenses` | `expenses.manage` | `expense/*` |
| POST `/customers/{id}/payments` | `debts.pay` | `debt/pay` |
| GET `/customers/{id}/debts`, `/payments`, `/statement` | `customers.manage` | `customer/statement` (statement = P-026 Option A) |
| POST `/purchases/{id}/pay` | `purchases.manage` | `purchase/pay` |
| POST `/purchases` with `amount_paid` > 0 | `purchases.manage` | `purchase/store` (B5 refusal lifted) |

**Design change from the proposal:** deposits and withdrawals take the session id in the URL.
The proposal had `/cash/deposits` and `/cash/withdrawals`, but legacy posts the session `id`.
A closed session therefore answers "This cash session is not open.", exactly like legacy.

## 4. Implementation [V]

- **Services:**
  - `App\Services\CashLedger`: open session, locks, `summary()`, `assertCashAvailable()`,
    `record()`, `rwf0()` (legacy `number_format($x, 0)`);
  - `App\Support\Cash\CashSummary`.
- **Actions:**
  - `Cash/{OpenCashSession, CloseCashSession, RecordCashMovement}`;
  - `Expenses/CreateExpense`;
  - `Debts/PayCustomerDebt`;
  - `Purchasing/{RecordSupplierPayment, PayPurchase}`;
  - `CreatePurchase` now calls `RecordSupplierPayment` before its `purchase_create` audit
    (the legacy order).
- **Input:**
  - `Support/Expenses/ExpenseInput`;
  - `Support/Debts/DebtAllocator` (pure, oldest debt first);
  - `Support/Http/LegacyInput`;
  - Form Requests in `Http/Requests/{Cash,Expenses,Debts}` and
    `Purchasing/PurchasePaymentRequest`;
  - `Concerns/LegacyFirstError`: forms that flash one message report only the first error.
- **Policies:**
  - new `CashSessionPolicy` and `ExpensePolicy`;
  - `CustomerPolicy::pay`, `PurchasePolicy::pay`.
  - **No change to the role matrix.**
- **Report:** `App\Reports\CustomerStatement`.
- **Formula:** expected = opening + (sale + debt_payment + deposit) − (supplier_payment +
  expense + owner_withdrawal + refund). It is grouped by `txn_type`, like legacy.

## 5. Lock order and transactions [V]

Each workflow runs in one transaction, including its audit row. The tests assert this lock
order with `DB::listen`:

| Workflow | Locks |
|---|---|
| Debt payment | customer → its open/partial debts (by id) → open cash session |
| Supplier payment | purchase → open cash session |
| Withdrawal, deposit, close | cash session |
| Open | organization row → open cash session |
| Expense | open cash session |

When a supplier payment fails, the purchase is not saved (tested).

## 6. Deliberate differences from legacy (P-023, M1–M8, plus M9) [V]

1. **M1:** opening a session locks the organization row first, so two simultaneous opens
   cannot both succeed.
2. **M2:** the session is locked before every "enough cash" check.
3. **M3:** the debt-payment session check runs inside the transaction. The messages keep
   the legacy order.
4. **M4:** deposits and withdrawals run in one transaction with their audit row.
5. **M5:** a foreign or unknown expense category gets 422 "Choose an expense category.".
6. **M6:** a typed expense category is created only together with the expense.
7. **M7:** a foreign or unknown session, customer or purchase gets 404.
8. **M8:** exact decimals.
9. **M9 (new, small, needs your OK):** a deposit, withdrawal or expense amount that rounds
   to 0.00 (for example `0.004`) is refused with the legacy "greater than 0" message.
   - Legacy would store a 0.00 movement.
   - Debt and supplier payments already refuse such amounts in legacy, with the same
     messages as here.

**Kept as legacy (P-024):**
- `debt_payments.customer_debt_id` stays NULL;
- `cash_session_id` is stored on non-cash debt payments and expenses;
- the global `EXP-####` sequence;
- non-cash supplier payments leave no payment row;
- cancelling a purchase does not reverse its payments;
- a stock manager may pay a supplier in cash.

The legacy expense audit is written for the rounded amount; for example "251 RWF: Bank fee"
for 250.50, the same in both apps.

## 7. Parity [V]

- `tests/parity/money_scenario.json`: 60 steps, 4 roles. It covers:
  - role refusals, open/close/deposit/withdraw with every error;
  - expenses (all errors at once, typed and reused categories, cash/mobile money/bank, not
    enough cash);
  - supplier payments (every error, three methods, paid at creation, cancelled purchase,
    a failed payment at creation rolls back);
  - credit debts with oldest-first payments, overpayment and no-debt messages;
  - close with variance and note, actions after closing, a second session.
- **Reference:** `tests/legacy_money_reference.php` runs the **real legacy controllers** on
  PHP 8.2 and writes `tests/reference/legacy_money_fingerprint.json`.
  - Credit debts come from the real legacy `create_sale()`.
  - In Laravel the same rows are written as a fixture, because sales are B7 (O-11).
- **Shared snapshot:** `tests/parity/money_snapshot.php` (9 tables, including the audit
  trail without the B7 `sale_create` rows).
- **Result:** `MoneyParityTest` gives 60/60 step outcomes and messages identical, and 9/9
  tables identical. The tables:
  - `cash_sessions` (2), `cash_transactions` (6), `expense_categories`, `expenses` (5),
    `customers`;
  - `customer_debts` (3), `debt_payments` (3), `purchases` (2), `audit_logs` (28).
- **Legacy on PHP 8.4:** the reference was run again on PHP 8.4.28; steps and snapshot are
  identical to the PHP 8.2 run. The committed fingerprint is the PHP 8.2 one.
- **Arithmetic:** 20,000 random sessions give the same expected cash from the exact formula
  as from the legacy float formula.
- **`rwf0()`:** equals `number_format($x, 0)` on edge values.

## 8. Laravel tests [V]

`php artisan test` on PHP 8.4.28, database `umucyo_laravel_test`: **139 passed, 1 skipped**
(the known B3 skip), 22,446 assertions.

New tests:

| File | Tests | Covers |
|---|---|---|
| `Feature/Money/MoneyApiTest` | 8 | reconciliation, enough-cash guard, M9, supplier payments (all methods, at creation, rollback, cancelled), expenses, oldest-first allocation, statement (period, reconciliation difference), lock order |
| `Feature/Money/MoneyRolesTest` | 1 | the 4 roles on every B6 endpoint; 403 before validation; nothing written |
| `Feature/Money/MoneyTenancyTest` | 1 | organization A cannot read, close, move, pay or link B's sessions, customers, purchases or expense categories; separate tills; `organization_id` in the input ignored |
| `Feature/Money/MoneyParityTest` | 1 | §7 |
| `Unit/MoneyLedgerMathTest` | 3 | allocator, `rwf0`, 20,000 reconciliation vectors |
| `Feature/Purchasing/InventoryPurchasingApiTest` | changed | the B5 "payment refused" test now checks that a mobile money or bank payment at creation moves no cash |

`vendor/bin/pint --test`: passed.

## 9. Legacy regression [V]

Run on `umucyo_live1011_test` (3307), PHP 8.2.12, after the legacy fixes:

| Check | Result |
|---|---|
| `scripts/lint.php` | no syntax errors |
| `scripts/verify-case-sensitive-paths.php` | passed |
| `tests/cross_tenant_test.php` | 38 passed, 1 known C5 finding (36/37 before + 2 new checks) |
| `tests/legacy_reference_test.php` | 92/92 (report fingerprint values unchanged; only its "generated" time was rewritten and then put back) |
| `tests/console_login_test.php` | 15/15 |
| `tests/acceptance.php` | 31/31 |
| `tests/render.php` | all screens clean |

## 10. Database safety [V]

- **Real `bar_management_db`:** 31 tables, 76 FKs; no `migrations`, `organization_user`,
  `platform_admins`, `sessions` or `personal_access_tokens` table; no parity
  organization. Only read-only queries were run against it.
- **`umucyo_laravel_test`:** 0 leftover cash, debt-payment or expense rows (tests run in
  transactions).
- **`umucyo_live1011_test`:** the reference runs added the disposable organizations:
  - 60: the B5 rerun;
  - 64: the first money run, where a wrong product payload was rejected and the later steps
    failed;
  - 65: the PHP 8.2 reference;
  - 66: the PHP 8.4 check.
- **MariaDB 10.4 fallback:** not touched.
- No migration, schema change, seeder, `DROP` or `TRUNCATE`.

## 11. Known issues and risks

1. **Concurrency in legacy:** legacy still opens sessions and withdraws cash without locks.
   Laravel is safe; legacy stays as it was (it is the production writer until cutover).
2. **The legacy statement page is still broken.** Fixing it is "later" (P-026).
3. **The B7 sale path must use `CashLedger::record()`** for `sale`/`refund` and lock the
   session last.
4. **Mobile money and bank supplier payments leave no payment record** (legacy shape). A
   `supplier_payments` table would be a later additive change (O-DB2).
5. **The parity credit debts in Laravel are fixtures** until B7 sales exist. B7 should re-run
   this scenario with real sales.

## 12. Git status [V]

- **Branch:** `phase-4-b1-laravel-foundation`, HEAD `96b55ac`, 5 commits ahead of origin,
  nothing pushed.
- **Uncommitted:** this B6 work, the three legacy fixes, `DECISIONS.md`, and the two
  proposal documents.
- **Protected files:** unchanged.

**Owner decisions needed:** accept B6 (including M9), commit (one B6 commit, or a separate
legacy-fix commit first), and push (O-12, still open).
