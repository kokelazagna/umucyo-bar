# Business Logic Catalog (legacy reference behaviour)

**Status: Verified inventory (2026-11-27).** Each entry cites the legacy implementation
[V]. The Laravel implementation must reproduce it exactly (parity tests), unless an
approved decision changes it. Re-read the function before porting it; line numbers
drift.

## 1. Cross-cutting rules [V]

- **Units:** stock is held in the base unit (`products.quantity_in_stock`, int).
  `product_units.conversion_factor` converts (seed: crate = 20 bottles). Lines store
  `quantity`, `unit_id` and `base_quantity`.
- **Money:** `decimal(15,2)` (23 columns) / `decimal(15,4)` (5 columns). Display via
  `rwf()` = `number_format(x, 0) . ' RWF'` (`app_helper.php:53`).
- **Atomicity:** `db_begin/commit/rollback` (`php_helper.php:159-176`). One transaction
  per workflow. `RuntimeException` triggers a rollback and a user message.
- **Locks:** `FOR UPDATE` on products (`purchase_service.php:25`), customers, debts, cash
  sessions and table sessions.
- **Audit:** `audit_log()` (`audit_service.php:10`) for sensitive events. Logging
  failures never break the workflow.
- **No deletion:** financial records are cancelled or reversed. FKs are `RESTRICT`.

## 2. Workflows

| # | Workflow | Legacy function | Rules to preserve |
|---|---|---|---|
| W1 | Login | `login_user` `auth.php:80`; `sync_login` `:107` | Username **or** email; active user; regenerate session; re-read the user every request; inactivity timeout |
| W2 | Create/update product + units | `create_product` `product_service.php:13`, `update_product` `:45` | Product + selling units in one transaction; unique code/barcode; prices ≥ 0 |
| W3 | Unit conversion / price change | `update_unit_conversion` `settings_service.php:16` | Price ≥ 0; records `product_price_history`; reason; audited |
| W4 | Stock adjustment | `apply_stock_adjustment` `stock_service.php:14` | Locks the product; result never < 0; `stock_adjustments` + `stock_movements` with balance; reasons (damage, count, expiry…) |
| W5 | Create purchase (draft) | `create_purchase` `purchase_service.php:38` | Lines in base units via the conversion factor; `cost_per_base_unit`; no stock change |
| W6 | Confirm purchase | `confirm_purchase` `:78` | Locks each product; stock += base qty; **weighted-average cost** `((oldQty·oldAvg)+(addQty·cost))/newQty`, or `cost` when newQty ≤ 0 (`:95`); movement `purchase`; audited |
| W7 | Cancel purchase | `cancel_purchase` `:112` | Refused if it is already cancelled, or if current stock < the purchased qty ("use a stock adjustment instead", `:130-135`); otherwise stock −= qty, and avg is reversed as `max(0, (qty·avg − removed·cost)/newQty)` (avg kept if newQty = 0) (`:137`); movement `purchase_cancel`; reason; audited |
| W8 | Pay supplier | `pay_purchase` `:154`, `record_purchase_payment` `:171` | Not for cancelled purchases; amount > 0 and paid + amount ≤ `total_cost` (`:177-183`); cash needs an open session **with enough cash** (`supplier_payment` out) |
| W9 | POS sale | `create_sale` `sale_service.php:22` | Discount ≥ 0; per line locks the product, checks "Not enough stock" (`:85`), `unit_cost = avg_cost` frozen (`:100,171`), `cost_total`; split payments; paid + credit = total; credit within the customer limit (customer locked, `:131`) or an audited override (`:191`); cash payments → `cash_transactions` `sale/in` (`:183`); stock movement `sale`; receipt number; audit `sale_create`/`discount` |
| W10 | POS duplicate guard | `pos_controller.php:68-90` | One-time form token; 409 if reused |
| W11 | Cancel sale | `cancel_sale` `sale_service.php:214` | Manager only; reason; restores stock at the frozen `unit_cost` (`:269`); refunds cash `refund/out` (`:253`); reverses the debt (locked, `:231-237`); reopens the table session if any (`:278`); audited |
| W12 | Open table session | `open_table_session` `table_service.php:30` | Locks the table row; **only one open session per table**; waiter assignment |
| W13 | Draft round add/update/clear | `add_draft_item` `:117`, `update_draft_item`, `clear_draft_items` | **Drafts never touch stock**; persisted on the server |
| W14 | Serve round | `serve_draft_round` `:213` | Locks products; stock deducted **exactly once**; lines added to the session's OPEN sale (the tab); stock never negative |
| W15 | Void served item | `void_served_item` `:308` | Manager; reason; compensating stock return and tab reduction; audited |
| W16 | Settle tab | `settle_table_session` `:370` | Split / partial payments; authorised credit; cash → session; closes the sale and session |
| W17 | Transfer / merge tables | `transfer_table_session` `:575`, `merge_table_sessions` `:624` | Manager; reason; target table free (transfer); audited |
| W18 | Open cash session | `open_cash_session` `cash_service.php:47` | Opening ≥ 0; refused if a session is already open (`:53`), which today is global and must become per organization (later per location, P) |
| W19 | Cash movement | `record_cash_transaction` `:71`, `deposit_cash` `:163`, `withdraw_cash` `:174` | Needs an open session (`assert_cash_session_open` `:189`); types: sale, debt_payment, deposit, supplier_payment, expense, owner_withdrawal, refund |
| W20 | Close / reconcile cash | `get_cash_summary` `:83`, `close_cash_session` `:126` | Session locked; **expected = opening + Σin − Σout** (`:105`); counted ≥ 0; a variance > 0.009 requires a note (`:138-141`); stores expected, counted and variance |
| W21 | Debt payment | `pay_customer_debt` `debt_service.php:14` | Customer and open debts locked (`:31-38`); applied to the oldest debts first (`ORDER BY id`); status open → partial → paid; cash → session |
| W22 | Expense | `create_expense` `expense_service.php:35` | Category (resolve or create); method; cash expense → session `expense/out` |
| W23 | Offline sync | `sync_process_one` `sync_service.php:107`, `sync_run_action` `:170` | `client_id` inserted into `sync_log` **before** running (UNIQUE) → `duplicate`; whitelist `pos_sale`, `table_draft_add`, `table_draft_update`, `table_serve`, `table_settle`, `expense_create`; same services as online; accepted/rejected with a message |
| W24 | Offline snapshot | `sync_snapshot` `:32` | Active products with units and prices, categories, customers with limits/debts, open cash session, expense categories |
| W25 | Backup / restore | `build_database_backup` `backup_service.php:32`, `restore_database_backup` `:124` | Whole DB (to change, P-007) |
| W26 | Dashboard trend | `get_sales_last_days` `dashboard_service.php:11` | Last N days of completed sales |

## 3. Reports (14) – `report_service.php::run_report` (:48) [V]

| Report | Builder | Calculation |
|---|---|---|
| Daily sales | `build_daily_sales_report` | Completed sales per day + payments by method + cancelled count |
| Grouped sales | `build_grouped_sales_report` | Month / week / year totals |
| Product sales | `build_product_sales_report` | Qty and revenue per product |
| Purchases | `build_purchases_report` | Purchases in the period |
| Stock balance | `build_stock_balance_report` | Qty × avg cost per product |
| Low stock | `build_low_stock_report` | qty ≤ min_stock |
| Expired | `build_expired_report` | expiry_date < today |
| Damaged | `build_damaged_report` | Damage adjustments |
| Supplier balances | `build_supplier_balance_report` | Purchases − payments |
| Customer debts | `build_customer_debt_report` | Open/partial debts |
| Daily expenses | `build_daily_expense_report` | Expenses by day/category |
| Gross profit | `build_gross_profit_report` (:357) | Per day: Σ`sales.total_amount` (completed) − Σ`sale_items.cost_total`; margin % |
| Net profit | `build_net_profit_report` (:385) | Gross − Σ expenses by category (+ stock write-off via `query_stock_write_off`, verify while porting) |
| Cash reconciliation | `build_cash_reconciliation_report` | Per session: expected vs counted |

Exports go through `xlsx_helper.php` (Excel built in memory). Period bounds come from
`report_day_bounds` in `Africa/Kigali`.

## 4. Known defects to fix, not to copy [V audit]

Tenant writes missing (C1–C3), unscoped reports/dashboard/tables/cash/debts (C4),
whole-DB backup (C5), the organization not checked at login (H4).

### Found in B5 (2026-12-04) [V]

Found by running the real legacy controllers (`tests/legacy_inventory_purchasing_reference.php`).
Details: `docs/reports/B5_INVENTORY_PURCHASING_REPORT.md` §18.

- **W4 crashes in the legacy app.** `stock_controller.php` never loads `sale_model.php`, so
  `apply_stock_adjustment` calls an undefined `update_product_stock()`. The result is a fatal
  error (HTTP 500) after the transaction was rolled back. This has been the case since v2.2
  (`f1d0961`). No manual adjustment can be saved; the live DB has 0 `stock_adjustments`.
- **W7 crashes in the legacy app.** `purchase_controller.php` never loads
  `supplier_validator.php`, so `validate_cancel_reason()` is undefined and a purchase cannot be
  cancelled.
- **W4: the posted direction is stored, not the applied one.** `stock_adjustments.direction`
  keeps the form field (default `decrease`) even when the type fixes the direction, so a
  "returned" row can say `decrease`.
- **W6/W7: the purchase row is not locked.** `lock_purchase` reads it without `FOR UPDATE`, so
  two simultaneous confirms could both pass the "pending" check.
- **Rounding: float results depend on the PHP version.** PHP 8.4 removed `round()`
  pre-rounding, so the float formulas give different 4-decimal averages and per-base costs on
  edge values than on PHP 8.2. Laravel computes exactly (bcmath, half away from zero). That
  equals the PHP 8.2 results on 6,000/6,000 recorded vectors. In a 200,000-case scan, 9
  reversal averages are off by 0.0001: the legacy float subtraction error.
