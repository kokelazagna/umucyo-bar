---
name: business-logic
description: Preserve and verify Umucyo Bar's business rules – stock base units, product conversion factors, weighted-average sale cost, stock movements, POS and table-tab calculations, purchases, cash sessions, payments, customer debts, expenses and audit logging – including financial correctness and duplicate prevention. Use when changing, porting to Laravel or reviewing any service in app/Services (sale, table, purchase, stock, cash, debt, expense, report, dashboard, sync) or when a stock, total, cost, cash or debt figure looks wrong.
---

# Business logic protection

## Purpose

Keep every financial and stock calculation exactly correct and every historical record
intact, in the legacy app and in its Laravel replacement.

## When to use

- Any change to the services/models that write sales, stock, cash, payments, debts,
  purchases or expenses.
- Porting such a feature to Laravel (parity).
- Investigating wrong numbers in reports, the dashboard or a cash reconciliation.

## Workflow

1. Read the full service function(s) and all their callers (controller, `table_service`,
   `sync_service`).
2. Write the current behaviour as worked numeric examples (inputs → rows written,
   totals, stock after, cash after, debt after, audit rows).
3. Make the smallest change, or port it with identical rules. Keep the existing
   rounding (RWF, 0 decimals in `rwf()`); confirm it before changing anything.
4. Correct errors with new adjusting records (stock adjustment, reversal, cancellation),
   never by editing history, and only with owner approval.
5. Test (see Verification) and document any behaviour change.

## Project-specific requirements (verify in code)

- **Units**: stock is held in the base unit (bottle/can) in
  `products.quantity_in_stock`. `product_units.conversion_factor` converts crates/packs
  (seed: 1 crate = 20 bottles).
- **Stock never negative**: sales, rounds and adjustments lock the product row
  (`FOR UPDATE`) and reject insufficient stock.
- **Stock history**: every change writes `stock_movements` (purchase, sale, cancellation,
  adjustment) with the resulting balance.
- **Cost**: confirming a purchase updates the weighted-average `avg_cost`.
  `sale_items.unit_cost` freezes it at sale time. Profit uses the frozen cost.
- **POS/tabs**: line totals from unit price × quantity; discount ≥ 0; payments may be
  split; paid + credit = total after discount; table rounds go draft → served → paid.
- **Credit**: `sales.credit_amount` → `customer_debts` → `debt_payments`. Limits are
  checked with the customer row locked.
- **Cash**: requires an open `cash_sessions` row (`assert_cash_session_open`). Every
  movement is a `cash_transactions` row. Closing compares counted with expected
  (opening + in − out).
- **Purchases**: draft → confirmed (stock in, cost update) → cancellation reverses.
  Supplier payments go through `record_purchase_payment`.
- **Expenses**: recorded with category, method and user. Cash expenses affect the open
  session.
- **Cancellation, not deletion**: rows stay; FKs are `ON DELETE RESTRICT`.
- **Atomicity**: one workflow = one transaction (`db_begin/commit/rollback`; Laravel
  `DB::transaction` + `lockForUpdate`). Errors throw and roll everything back.
- **Audit**: sensitive operations write `audit_logs` (`audit_service.php`).
- **Duplicate prevention**: online submits are protected against double-submits.
  Offline actions use `client_id` idempotency (`offline-pwa`).
- **Tenancy**: every query and lock is organization-scoped (`multi-tenancy-security`).

## Safety restrictions

- Never silently change a rule, a formula, rounding or a status flow. State the change
  and get owner approval.
- Never recompute or edit historical sales, costs, movements or cash rows.
- No schema change here (use `database-safety`).

## Verification

- `tests/acceptance.php` and the relevant feature tests pass (real output).
- Reconciliation on a test DB: stock before + purchased − sold ± adjustments = stock
  after = the last `stock_movements` balance; cash expected = opening + in − out; debt
  balance = credit − payments; sale totals = Σ lines − discount = Σ payments + credit.
- A duplicate test: the same submit twice (online) and the same `client_id` twice
  (offline) create exactly one record.
- Concurrency reasoning: which rows are locked, in what order.
- Laravel parity: identical results to the legacy implementation for the same inputs.

## Deliverables

- Before/after behaviour with worked numeric examples.
- Files changed, tests run with real output, reconciliation and duplicate-test results.
- An explicit list of anything not verified.
