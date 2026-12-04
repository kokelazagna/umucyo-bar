# B5 – Inventory & purchasing: design proposal

**Date:** 2026-12-04. Written before implementation, from a full read of the legacy code
(`stock_controller.php`, `stock_service.php`, `stock_model.php`, `stock_validator.php`,
`purchase_controller.php`, `purchase_service.php`, `purchase_model.php`,
`purchase_validator.php`, `supplier_service.php::resolve_or_create_supplier`,
`supplier_validator.php::validate_cancel_reason`). The results are in
`B5_INVENTORY_PURCHASING_REPORT.md`.

## 1. CashLedger dependency (the boundary)

**Verified legacy dependency.** `record_purchase_payment()` (`purchase_service.php`) is the only
money path in purchasing. Two callers use it:

1. **`pay_purchase()`** (W8).
2. **`create_purchase()`**, which calls it when the form's `amount_paid` > 0, inside the same
   transaction.

For `payment_method = cash` it needs three things from the cash module:
- `get_open_cash_session()`;
- `get_cash_summary()` (the expected drawer cash);
- `record_cash_transaction(..., 'supplier_payment', 'out', ...)`.

Mobile money and bank payments do not touch the cash tables.

**Boundary applied (the owner's preferred option): B5 has no money movement at all.**
- **In B5:** stock adjustments, plus purchase create, confirm and cancel.
- **Deferred to the start of B6:**
  - `PayPurchase`;
  - the "amount paid now" field of purchase creation, for every method, so the supplier
    payment is implemented once, on top of the real `CashLedger`.
- **No CashLedger in B5, temporary or otherwise.**

**How B5 creation behaves.**
- Laravel validates `amount_paid` and `payment_method` with the legacy messages.
- An `amount_paid` above 0 is then refused (422) with an explicit message.
- No legacy behaviour is lost, because Laravel is not user-facing and the legacy app stays the
  only writer.

**Owner confirmation item.** Non-cash payments (mobile money and bank) could technically run in
B5 without the cash tables. They were deferred anyway, so that the payment rules and audit wording
are written once. Say so if you want them in B5.

## 2. Endpoints (all `auth:sanctum` + `tenant`)

| Method + path | Ability (legacy) | Legacy source |
|---|---|---|
| `GET /api/v1/stock/movements` (product, type, from, to, page) | `stock.manage` | `stock_index` / `search_stock_movements` |
| `GET /api/v1/stock/adjustments` (type, from, to, page) | `stock.manage` | `stock_adjustments` / `search_stock_adjustments` |
| `POST /api/v1/stock/adjustments` | `stock.manage` | `stock_store` → `apply_stock_adjustment` (W4) |
| `GET /api/v1/purchases` (q, supplier, status, from, to, page) | `purchases.manage` | `purchase_index` / `search_purchases` |
| `POST /api/v1/purchases` | `purchases.manage` | `purchase_store` → `create_purchase` (W5) |
| `GET /api/v1/purchases/{id}` (with items) | `purchases.manage` | `purchase_show` |
| `POST /api/v1/purchases/{id}/confirm` | `purchases.manage` | `confirm_purchase` (W6) |
| `POST /api/v1/purchases/{id}/cancel` | `purchases.manage` | `cancel_purchase` (W7) |

There are 8 routes. The role check runs before validation. Another organization's ids answer 404.
Every message is the legacy message, word for word.

## 3. Classes

- **`App\Services\Money`:** decimal-string arithmetic (bcmath, no floats). `round()` rounds half
  away from zero, like PHP `round()` and `number_format()`.
- **`App\Services\CostingService`:**
  - WAC on receipt: `((oldQty·oldAvg)+(addQty·cost))/newQty`, or `cost` when newQty ≤ 0, rounded
    to 4 decimals;
  - WAC on reversal: `max(0, ((qty·avg)−(remove·cost))/newQty)`, or the old avg when newQty ≤ 0;
  - per-base cost `round(cost/factor, 4)`;
  - line total `round(qty·cost, 2)`.
- **`App\Services\StockLedger`:** locks a product (`FOR UPDATE`, tenant-scoped), writes the new
  stock and/or cost, and appends the `stock_movements` row with the resulting balance. It is the
  only writer of stock. It refuses a negative balance.
- **Actions:**
  - `Inventory\AdjustStock`;
  - `Purchasing\CreatePurchase`;
  - `Purchasing\ConfirmPurchase`;
  - `Purchasing\CancelPurchase`.

  Each runs in one `DB::transaction`.
- **Support:** `Purchasing\PurchaseInput` reproduces `purchase_collect_input()`, with the same
  checks, the same order and every error collected. `PurchaseReference` reproduces
  `next_purchase_reference()`: `PUR-YYYYMMDD-NNNN`, a global daily sequence and 3 attempts on a
  duplicate.

## 4. Lock order

| Workflow | Legacy | Laravel |
|---|---|---|
| Adjustment | unit lookup (no lock), product `FOR UPDATE` | same |
| Confirm | purchase read **without** a lock (despite the comment), then products in item-id **ASC** order | purchase `FOR UPDATE` first, then products in item-id ASC order |
| Cancel | purchase read without a lock, then products in item-id **DESC** order | purchase `FOR UPDATE` first, then products in item-id DESC order |

The product order is identical. Locking the purchase row first is a deliberate improvement: two
concurrent confirms can no longer both pass the "pending" check and add the stock twice.

## 5. Planned deliberate differences (to confirm)

1. **`stock_adjustments.direction` stores the direction actually applied.** Legacy stores the
   posted field (default `decrease`), so a "returned" adjustment is recorded as `decrease`
   although stock went up. The legacy adjustments list then shows it as a loss. The stock
   movement is correct in both apps.
2. **A supplier typed on the purchase form ("Other / new supplier…") is created in the purchase
   transaction.** It is only created if the purchase is saved. Legacy creates it before
   validating the lines and keeps it when the purchase fails.
3. **The purchase row is locked**, as described in §4.
4. **`amount_paid` > 0 is refused until B6**, as described in §1.
5. **An unknown or foreign purchase id answers 404** (B4 rule) instead of a flash
   "Purchase not found.".

## 6. Parity scenario (B4 harness pattern)

`tests/parity/inventory_purchasing_scenario.json` runs through the real legacy controllers
(`legacy_action_runner.php`). It covers:
- adjustments: every type, both correction directions, the below-zero refusal, a bad unit, a
  bad reason, a bad quantity and the role refusals;
- purchases: multi-unit lines (crate × 24); a repeating-decimal cost (WAC to 4 decimals); a
  validation set (date, future date, notes, line errors, empty purchase, inactive supplier,
  inactive product, foreign unit); confirm; confirm again; cancel of a pending purchase and of a
  confirmed one; the cancel guard after stock was removed; cancel again; bad reasons; the
  cashier's refusal.

The end-state snapshot compares five tables, with the legacy values to the last digit:
- `products` (stock, `avg_cost`, `purchase_price`);
- `stock_movements`;
- `stock_adjustments`;
- `purchases` and `purchase_items`;
- the audit trail.

The supplier-history totals are re-checked against real purchases.
