# B7 – Sales: legacy inspection and design proposal

**Date:** 2026-12-04. **Status:** proposal, **waiting for owner approval**. No B7 code
was written and no database was changed.

**Scope:** POS checkout with idempotency, split payments, credit sales, receipt data,
sale history and cancellation (W9–W11, `B2_B12_EXECUTION_MAP.md` B7 card).

**Labels:**
- **[V]** verified on 2026-12-04 by reading the code, running a query on the test copy
  `umucyo_live1011_test`, or running a test.
- **[P]** proposal.
- **[Q]** owner question.

## 0. State check [V]

- **Branch and HEAD:** `phase-4-b1-laravel-foundation` at `4b88a0e`, 8 commits ahead of
  origin, nothing pushed. `master` is at `5bdf5ce`.
- **Working tree:**
  - `tests/reference/legacy_report_fingerprint.json`: line endings only
    (`git diff --ignore-cr-at-eol` is empty);
  - the two handoff documents from today;
  - this proposal.
- **Cross-tenant test**, re-run today: 38 passed, 1 known failure (C5, backup export),
  0 new failures.

## 1. Legacy sales code: what it really does

### 1.1 Files and routes

| Route (`?url=`) | Code | Roles | Answer |
|---|---|---|---|
| `pos/index` | `pos_controller.php:26-83` | manager, cashier (owner always passes, `auth.php:160`) | POS page; sets the one-time `$_SESSION['pos_token']` (`:68-69`) |
| `pos/checkout` (POST, fetch) | `pos_checkout` `pos_controller.php:86-154` → `create_sale` `sale_service.php:22-210` | manager, cashier | JSON: `{ok:true, receipt_url}`, or `{ok:false, message}` with 409/422 |
| `sale/index` | `sale_controller.php:26-44` → `search_sales` `sale_model.php:9-35` | manager, cashier | Paged list; filters `q` (receipt LIKE), `status` (completed/cancelled), `from`, `to` |
| `sale/receipt?id=` | `sale_controller.php:46-64` | manager, cashier | Receipt view `app/Views/sales/receipt.php` |
| `sale/cancel` (POST) | `sale_controller.php:66-82` → `cancel_sale` `sale_service.php:214-294` | **manager** (`:18`) | Flash + redirect |
| `sync/push` `pos_sale` | `sync_service.php:170-…` | — | **B10**, out of scope. It calls the same `create_sale` |

### 1.2 Checkout request fields (`pos_checkout`) [V]

| Field | Read as | Controller-level error |
|---|---|---|
| `checkout_token` | `post_text` | missing session token or no `hash_equals` match → **409** "This sale form is out of date or was already submitted. Check Sales History, then reload the POS page." |
| `product_id[]`, `unit_id[]`, `quantity[]` | parallel lists; quantity `ctype_digit` or 0 | — |
| `pay_method[]`, `pay_amount[]`, `pay_ref[]` | a line with an empty amount is skipped; reference cut to 60 characters | amount not numeric or < 0 → 422 "A payment amount is not valid." |
| `discount` | empty → `0` | not numeric → 422 "The discount is not a valid number." |
| `customer_id` | `post_int`, or `__other__` + `customer_other` → `resolve_or_create_customer` (`customer_service.php:13`) | name not 2–120 characters → 422 "Type the customer name (2 to 120 characters)." |
| `override_limit` | non-empty = true | — |

The token is cleared **only after success** (`:149`). A failed checkout (422) keeps it,
so the same form can be submitted again.

### 1.3 `create_sale`: checks in order (the first failure wins) [V]

1. Open cash session, read **before** the transaction and **not locked** (`:24`): "No
   cash session is open. Open one in Cash Management first."
2. Empty cart: "The cart is empty."
3. `discount` rounded to 2 decimals and below 0: "Discount cannot be negative."
4. Discount above 0 and the role is not owner/manager: "Only a manager or the owner can
   give a discount."
5. Each payment method must be one of cash, mobile_money, bank: "Invalid payment
   method." Amounts rounded to 2 decimals that are ≤ 0 are then **dropped silently**.
6. Then a transaction (retry loop, see 1.6). For each line, **in cart order**:
   1. quantity outside 1–100000: "Line N: quantity must be a whole number from 1 to 100000.";
   2. `product_units` row with this id and product_id: "Line N: invalid unit for this product.";
   3. product locked `FOR UPDATE`, scoped to the organization (`find_product_locked`,
      `product_model.php:178`), and active: "Line N: this product is not available for sale.";
   4. `base = qty × conversion_factor`; if stock < base: `Not enough stock for "NAME": S
      UNIT(s) available, B requested.`;
   5. unit `selling_price` ≤ 0: `"NAME" has no selling price for UNIT.`;
   6. **stock is written at once** (`update_product_stock`). A second line for the same
      product re-reads the lowered stock.
   7. Line values:
      - `subtotal = round(qty × price, 2)`;
      - `unit_cost = avg_cost` (**frozen**);
      - `cost_total = round(base × avg_cost, 2)`;
      - `balance_after`.
7. `subtotal = round(Σ line subtotals, 2)`; discount > subtotal + 0.009: "Discount cannot
   be more than the subtotal."
8. `total = round(subtotal − discount, 2)` ≤ 0: "The sale total must be greater than 0."
9. `paid = round(Σ payments, 2)` > total + 0.009: "Payments (P RWF) are more than the
   total (T RWF)."
10. `credit = round(max(total − paid, 0), 2)`; below 0.01 it is set to 0.
11. If `customer_id` > 0: customer locked `FOR UPDATE`, scoped to the organization, and
    active. Otherwise: "The selected customer is not active." (This also covers a
    customer of another organization.)
12. If credit > 0:
    - no customer: "Select a customer to sell on credit, or record payments that cover
      the total.";
    - limit ≤ 0: "NAME is not authorized for credit (credit limit is 0).";
    - current debt + credit > limit + 0.009 without override: "Credit limit exceeded for
      NAME: limit L RWF, current debt D RWF, this sale adds C RWF." followed by " Tick
      "Authorize over limit" to allow it." for managers, or " Ask a manager to authorize
      it." for others;
    - with override but not a manager: "Only a manager or the owner can authorize a sale
      over the credit limit."

### 1.4 `create_sale` writes (one transaction) [V]

1. **`sales`** (`insert_sale`):
   - `receipt_no` from `next_receipt_number`;
   - `customer_id`;
   - `cash_session_id` = the open session, **also for non-cash sales**;
   - `subtotal`, `discount`, `total_amount`;
   - `amount_paid = paid`, `credit_amount`;
   - `status = completed`, `sold_by`;
   - `discount_by` = the user when the discount is above 0.
2. **Per line:**
   - `sale_items` row;
   - `stock_movements` row: type `sale`, change −base, `balance_after`,
     `unit_cost = avg_cost`, reference `sale`/id, reason "Sale REC-…".
3. **Per payment:** a `payments` row (method, amount, reference or NULL, `received_by`).
   Cash payments also get a `cash_transactions` row `sale`/`in` with reference
   `sale`/id and description "Sale REC-…". There is **no "enough cash" check** (it is
   money coming in).
4. **Credit:**
   - `customer_debts` row: `original_amount = balance = credit`, `paid_amount 0`,
     `open`;
   - `customers.current_debt += credit`;
   - over the limit with override: audit `credit_limit_override`.
5. **Audit:**
   - `discount` with text "REC…: D RWF off S", when a discount is given;
   - `sale_create` with text "REC… total T RWF".

**Lock order:** products (in cart order) → customer. The cash session is not locked.

### 1.5 `cancel_sale` [V]

The reason must be 3–255 characters ("Enter a reason for cancelling (3 to 255
characters)."); manager only. In one transaction:

1. `find_sale_row`: scoped to the organization, **not locked**. Unknown id: "Sale not
   found." Status `open`: "This is still an OPEN table bill. Void the served items (with
   a reason) or close the table session instead of cancelling." Not `completed`: "This
   sale is already cancelled."
2. **Debt** of the sale, locked:
   - `paid_amount` > 0: "This credit sale already has debt repayments, so it cannot be
     cancelled.";
   - otherwise the customer is locked, `current_debt = max(0, current_debt −
     original_amount)`, and the debt becomes `cancelled` with `balance = 0`.
3. **Cash refund:** Σ cash `payments` of the sale. If it is above 0:
   - the **current** open session (unlocked) is required: "Open a cash session first:
     this sale was paid with cash, which must be refunded from the till.";
   - `cash_transactions` row `refund`/`out`, description "Refund for cancelled sale REC…";
   - **no "enough cash" check.**
4. **Stock:** for each `active` line (by id), the product is locked, `+base` is added
   back, and a movement `sale_cancel` is written at the **frozen** `unit_cost`, with
   reason "Sale REC… cancelled: REASON". `avg_cost` is not touched.
5. `sales`: `status = cancelled`, `cancelled_by`, `cancelled_at = NOW()`, `cancel_reason`.
6. **Table bill** (`table_session_id` set) whose session is `closed`:
   - the session is reopened: `status open`, `closed_at`/`closed_by` NULL, notes
     "Reopened after bill cancellation";
   - the table becomes `occupied`;
   - audit `table_session_reopen` with text "Reopened after cancelling bill REC…".
7. Audit `sale_cancel` with text "REC…: REASON".

Success flash: "Sale cancelled. Stock was restored and the movements were recorded."

### 1.6 Receipt number [V]

- Format `REC-YYYYMMDD-NNNN` (PHP date in Africa/Kigali). The counter restarts each day.
- The counter is **global across organizations** (`MAX` over all `sales`), because
  `sales.receipt_no` has a **global UNIQUE** key besides `uq_sales_receipt_org`.

### 1.7 Legacy findings (new, not yet in any document) [V]

| # | Finding | Evidence | Impact |
|---|---|---|---|
| F1 | **The receipt shows no lines and no payments.** `get_sale_items` and `get_sale_payments` filter on `organization_id`, a column that `sale_items` and `payments` **do not have** | `sale_model.php:55,61`; `SHOW CREATE TABLE`; the query returns `ERROR 1054 Unknown column 'i.organization_id'`; `executeQuery` swallows the error and returns `data = null` | Every receipt prints a header and totals only. The table tab page (`table_controller.php:148`) also loses its payments. `tests/render.php` only checks the word "Receipt", so it did not catch this |
| F2 | **The receipt-number retry never runs.** The loop retries only when the error message contains `receipt_no`, but `executeQuery` catches the duplicate key and `create_sale` then throws "The sale could not be saved. Please try again." | `sale_service.php:165-166,204`; `php_helper.php:62-117`; `mysqli_report(OFF)` | Two sales in the same second: the second fails with that message (no duplicate is stored) |
| F3 | **The checkout token is not concurrency-safe.** Two requests carrying the same token both pass `hash_equals` before either clears it | `pos_controller.php:89,149` (PHP's file session lock serializes requests of one session, so this needs two sessions or session locking switched off; **[A]**, not tested) | A double click is safe in practice; it is not a database guarantee |
| F4 | **Concurrent double cancel.** The sale row is read without a lock, so two cancels can both see `completed` | `sale_model.php:67-71` | Double restock and double refund. For credit sales, debt is reversed twice (clamped at 0) |
| F5 | **A new customer typed at the till is committed even if the sale fails.** `resolve_or_create_customer` runs before `create_sale`'s transaction | `pos_controller.php:138-140` | Orphan customers (low impact) |
| F6 | **Sale write results are not checked:** `update_product_stock`, `insert_stock_movement`, `insert_payment`, `record_cash_transaction`, `insert_customer_debt` | `sale_service.php:94,176-189` | A failed write is not detected (theoretical) |

## 2. Laravel building blocks to reuse [V]

- **Abilities** (`Support/Auth/Abilities.php`), already in the role matrix:
  - `pos.sell` = manager, cashier;
  - `sales.view` = manager, cashier;
  - `sales.cancel` = manager.

  Owner always passes.
- **`StockLedger::lock/move`**: the only stock writer. `move` refuses a negative balance.
- **`CashLedger`**: `openSession`, `lockOpenSession`, `record(SALE | REFUND)`. It is the
  only `cash_transactions` writer. **No second ledger.**
- **`Money` (bcmath), `AuditLogger`.**
- **`LegacyCodes`**: the global-sequence pattern. B7 adds a receipt-number generator
  that follows the same rule.
- **Models:**
  - `Sale` (tenant-scoped, `PreventsDeletion`);
  - `SaleItem` and `Payment` (no `organization_id`, reached through the sale);
  - `CustomerDebt`, `TableSession`, `BarTable`, `SyncLog`.
- **Enums:**
  - `SaleStatus` (completed, cancelled, open);
  - `StockMovementType::Sale` / `SaleCancel`;
  - `PaymentMethod` (cash, mobile_money, bank).
- **Conventions:**
  - `can:` middleware before validation;
  - `FindsRouteRecord` gives 404 for a foreign route id;
  - `LegacyFirstError`;
  - legacy messages word for word;
  - `RowResource` without `organization_id`;
  - `PerPage` pagination.

## 3. Proposed endpoints [P]

Four endpoints. The receipt is the sale detail; no separate receipt or token endpoint is
needed with the idempotency design in §4.

| # | Method and URI | Ability | Purpose |
|---|---|---|---|
| 1 | `POST /api/v1/sales` | `pos.sell` | Checkout (W9/W10) |
| 2 | `GET /api/v1/sales` | `sales.view` | History; filters `q`, `status` (completed/cancelled), `from`, `to`; newest first; paged |
| 3 | `GET /api/v1/sales/{sale}` | `sales.view` | Detail and receipt data |
| 4 | `POST /api/v1/sales/{sale}/cancel` | `sales.cancel` | Cancellation (W11) |

### 3.1 `POST /api/v1/sales` (checkout)

**Request (JSON):**
- `client_id` (required, §4);
- `items[]`: `{product_id, unit_id, quantity}`;
- `payments[]`: `{method, amount, reference}`;
- `discount`;
- `customer_id`, or `"__other__"` with `customer_other`;
- `override_limit` (boolean).

**Validation:**
- Form Request with the controller-level messages of §1.2.
- Then the `CreateSale` action with the §1.3 checks and messages in the **same order**.
  They are reported as 422 `{message, errors: {field: [msg]}}` with the first error only.

**Transaction (one per checkout) and lock order:**

1. Insert the idempotency row (§4).
2. The cash session is checked first without a lock, so "No cash session is open…"
   stays the first error.
3. Lock the distinct products in **ascending id** order. The lines are still checked in
   cart order with a running stock per product.
4. Create the "Other" customer, if any (S6).
5. Lock the customer.
6. Lock the open cash session **last** and check it again (same message if it was
   closed meanwhile).
7. Write the sale, items, stock movements (`StockLedger`), payments, cash `sale`/IN
   rows (`CashLedger`), debt and `current_debt`, and the audit rows (§1.4).

**Responses:**
- **201** with the sale detail (§3.3).
- **422** on a validation or business error.
- **409** on a duplicate (§4).
- **403** for a wrong role.

**Tenancy:**
- All reads are scoped to the session organization.
- Foreign product, unit or customer ids in the body give the **legacy 422 messages**
  ("invalid unit…", "not available for sale", "The selected customer is not active.").
- `organization_id` sent in the request is ignored.

### 3.2 `GET /api/v1/sales`

- Same filters as `search_sales`.
- Each row adds `customer_name` and `seller_name`.
- Read only.

### 3.3 `GET /api/v1/sales/{sale}` (detail and receipt)

**Fields:**
- **Header:** id, `receipt_no`, `sale_date`, status, `subtotal`, `discount`,
  `total_amount`, `amount_paid`, `credit_amount`.
- **Names:** `customer_name`, `customer_phone`, `seller_name`.
- **Cancellation:** `cancelled_at`, `cancelled_name`, `cancel_reason`.
- **Table:** `table_session_id`.
- **`items[]`:** `product_name`, `unit_name`, quantity, `unit_price`, subtotal,
  `line_status`.
- **`payments[]`:** method, amount, reference, `paid_at`.

**Behaviour:**
- Items and payments are **actually returned** (S9; legacy F1 loses them).
- `unit_cost` and `cost_total` are **left out of the receipt** for cashiers **[Q4]**.
  Legacy does not show them on the receipt.
- **No writes.** A foreign id answers 404.

### 3.4 `POST /api/v1/sales/{sale}/cancel`

- **Request:** `reason`, 3–255 characters, with the legacy message.
- **Response:** 200 with the sale detail.
- **Errors:**
  - 404 for an unknown or foreign sale;
  - 422 with the legacy messages of §1.5, in the same order;
  - 403 for a non-manager.

**Transaction and lock order:**
1. **The sale `FOR UPDATE` first** (S2).
2. The debt.
3. The customer.
4. The products, by `sale_items.id`.
5. The table session.
6. The cash session **last**: `CashLedger::lockOpenSession` and `record(REFUND)`.

The refund keeps the legacy rule: **no "enough cash" check [Q3]**.

**Writes:** the same as §1.5, including the table session reopen and its audit row.

## 4. Idempotency design [P]

**What is required:**
- A duplicate checkout never creates a second sale, also when the two requests run at
  the same time.
- A database constraint stops it, not a "does it exist?" check first.
- Changing other request fields does not get around it.

| Option | Schema change | Concurrency-safe | Notes |
|---|---|---|---|
| A. Legacy one-time session token | none | **No.** Both requests read the session before either one writes it (F3); Laravel database sessions are written at the end of the request | Rejected |
| **B. Reuse `sync_log.client_id`** (existing `UNIQUE KEY uq_sync_client`) | **none** | **Yes.** The insert is the first statement of the sale transaction. A concurrent duplicate waits on the unique-index lock and then gets a duplicate-key error | **Recommended** |
| C. New table `sale_requests` (org, key UNIQUE, hash, sale_id) | **additive migration**: needs approval and a verified backup | Yes | Cleaner separation; also usable by B10 |

**Option B in detail:**

1. **The key.** The client sends `client_id`, checked with the offline format
   `^[A-Za-z0-9._-]{8,64}$` (`sync_service.php:114`). It is the same kind of key the
   offline queue already uses, so B10 can share it.
2. **The row.** Inside the checkout transaction, first insert into `sync_log`:
   - `organization_id`, `client_id`, `user_id`;
   - `action_type = 'pos_checkout'`, a new value. The column is VARCHAR(40) with no
     enum, so this is not a schema change;
   - `payload = {"hash": sha256(normalized request), "request": …}`;
   - `status = 'accepted'`, `result_ref_type = 'sale'`, `result_ref_id` set after the
     sale insert.

   If the sale fails (422), the transaction rolls back and the row goes with it, so the
   same key can be retried. This matches legacy, where a failed checkout keeps its token.
3. **A duplicate key** (the first request committed) returns **409**:
   - same organization and same hash: the legacy message word for word, plus
     `sale_id` and `receipt_no` of the original sale;
   - same organization, different hash: 409 "This checkout key was already used for a
     different sale." (new message);
   - another organization's row: 409 with the legacy message and nothing else, so the
     other organization's data is never revealed.

   The key is global (the UNIQUE index is global), so random keys (UUID v4) are the
   client's job.
4. **Concurrent duplicates.** The second insert blocks until the first transaction
   ends:
   - the first commits: the second gets 409;
   - the first rolls back: the second runs normally.

   The receipt-number retry (S5) runs in a fresh transaction, which inserts the row
   again.

**Cost of option B:**
- `sync_log` now also records online checkouts. No legacy screen reads `sync_log`
  **[V]**: it is only written by `sync_service.php` and read by `legacy_reference_test.php`.
- The legacy online POS keeps its session token. The two apps never handle the same
  request.

**No migration is needed for option B or option A.** Option C needs one **[Q1]**.

## 5. Proposed deliberate differences [P]

| # | Difference | Why |
|---|---|---|
| S1 | Idempotency by `client_id` in `sync_log` (§4) instead of the session token; 409 carries the original sale | Concurrency-safe (F3); API clients have no POS page session |
| S2 | The sale row is locked first on cancel | Prevents double restock, refund and debt reversal (F4) |
| S3 | Products are locked in ascending id order; messages stay in cart order | No deadlocks between carts with lines in different orders |
| S4 | The cash session is locked last and re-checked inside the transaction (checkout and refund) | B6 M2/M3 pattern; legacy reads it before the transaction |
| S5 | The receipt-number retry really runs: up to 3 attempts on a duplicate key; otherwise the legacy message "The sale could not be saved. Please try again." | Legacy intent (F2); the global sequence is kept |
| S6 | A new "Other" customer is created inside the sale transaction | F5; B6 M6 pattern |
| S7 | Exact decimals (bcmath) for all money and cost values; same 0.009 tolerances | B6 M8. Float edge cases may differ; checked with recorded vectors as in B5 |
| S8 | A foreign or unknown **route** id gives 404; body ids keep the legacy 422 messages | B4–B6 M7 pattern |
| S9 | The receipt detail returns lines and payments | F1 |

**Kept as legacy (not changed):**
- `cash_session_id` is set on non-cash sales.
- Overpayment is refused (no change given).
- Payments that round to 0 are dropped silently.
- No "enough cash" check on refunds [Q3].
- The refund goes to the **current** open session.
- `current_debt` is clamped at 0 on reversal.
- A credit sale with repayments cannot be cancelled.
- `avg_cost` is not touched on cancel.
- A cancelled table bill reopens its session.
- The receipt and counter are global.
- `unit_cost` keeps 4 decimals.

## 6. Parity scenario [P]

`tests/parity/sales_scenario.json`, replayed by a new `tests/legacy_sales_reference.php`
(real legacy controllers, PHP 8.2 reference) and `platform/tests/Feature/Sales/SalesParityTest.php`.

**Runner extension:** `legacy_action_runner.php` gets two small, additive changes:
- optional session values, to seed `pos_token`;
- capture of a JSON body (`json_response`).

**Setup steps:**
- 2 products, one with a crate unit and one with no selling price;
- an inactive product;
- opening stock;
- customers: one with a limit, one with limit 0, one inactive;
- the cash session.

| Group | Steps |
|---|---|
| Errors before any write | no open session; empty cart; negative discount; discount by a cashier; invalid method; bad quantity; foreign or invalid unit; inactive product; no selling price; not enough stock (also across two lines of the same product); discount > subtotal; total 0; overpayment; inactive or foreign customer; credit without a customer; limit 0; over limit without override (cashier and manager wording); override by a cashier |
| Successful sales | cash sale; split cash + mobile money + bank with references; crate line (conversion); same product on two lines; manager discount; credit sale; partial pay + credit; manager over-limit override (audit); "Other" new customer |
| Duplicates | same key after success → 409; same key after a failed (422) attempt → accepted; same key with a different cart → 409 |
| Cancel | cash sale (refund OUT, restock at the frozen cost); credit sale (debt cancelled, `current_debt`); repeat cancel → "already cancelled"; credit sale with a repayment → refused; cash sale with no open session → refused; cashier → 403; short reason → 422; table bill (fixture, like B6 `credit.sale`) → session reopened |
| Roles | stock_manager checkout → 403; cashier list and detail allowed |

**End-state tables compared**, normalized as in B6:
- `sales`;
- `sale_items`;
- `payments`;
- `stock_movements`;
- `products` (stock, `avg_cost`);
- `cash_transactions`;
- `customer_debts`;
- `customers.current_debt`;
- `audit_logs`;
- `table_sessions` and `bar_tables` status.

Not compared: `sync_log`, which only Laravel writes (S1). It is tested separately.

**Expected values:** only from the legacy run, never typed by hand.

## 7. Test plan [P]

**Functional:**
- Every endpoint and every message, through the parity test.
- Totals, the response shape and pagination filters.

**Financial integrity:**
- Σ payments + credit = total.
- One `cash_transactions` row per cash payment, and one refund on cancel.
- Expected cash after a sale and after a cancel.
- The debt balance and `current_debt`.
- Decimal vectors (S7).
- No double posting on a replay.

**Stock integrity:**
- Base-unit deduction.
- Never negative, including the same product on two lines.
- One movement per line; `balance_after` chain.
- Frozen `unit_cost` / `cost_total` after a later purchase changes `avg_cost`.
- Restock at the frozen cost.

**Security:**
- The 4 roles on 4 endpoints.
- Cross-tenant for:
  - route ids (404);
  - body ids (product, unit, customer → legacy 422);
  - a foreign `client_id` row → 409 with no data leak;
  - `organization_id` in the body ignored.

**Concurrency:** two real processes (proc_open workers on `umucyo_laravel_test`):
- the same `client_id` at the same time → exactly 1 sale and 1 stock deduction;
- two cancels of one sale → exactly 1 reversal;
- two carts locking products in opposite order → no deadlock failure.

**Regression:**
- the full Laravel suite;
- B4, B5 and B6 parity;
- legacy reference, acceptance, login and cross-tenant (C5 only);
- `lint.php` and the case-sensitive path check;
- Pint;
- `route:list`;
- the DB safety checks (real DB unchanged, 10.4 untouched).

## 8. Database safety

- **No schema change** with option B (or A).
- Tests run only on `umucyo_laravel_test` and `umucyo_live1011_test`.
- The real `bar_management_db` and the 10.4 fallback are not touched.
- No dual writes; legacy stays the only production writer.

## 9. Owner decisions

| # | Question | Recommendation |
|---|---|---|
| Q1 | Idempotency: B (`sync_log.client_id`, no schema change), C (new table, migration) or A (session token, not concurrency-safe)? | **B** |
| Q2 | Approve deliberate differences S1–S9? | Yes |
| Q3 | Refund on cancel: keep legacy (no "enough cash" check, the drawer can go below 0) or add the B6 check? | **Keep legacy** (a new check would be a new business rule) |
| Q4 | Leave `unit_cost` / `cost_total` out of the sale detail for cashiers? | Yes (legacy never shows cost on the receipt) |
| Q5 | Include the table-bill reopen in B7's cancel (legacy behaviour), tested with a fixture? | **Yes**; B8 builds the table workflows |
| Q6 | Legacy fix for F1 (receipt lines and payments): drop the two invalid `organization_id` filters, scope through `sales` instead. A small change in `sale_model.php` (not protected) | Yes, as a separate small legacy commit like `a097e81`; later if preferred |
| Q7 | Push of B2–B6 (O-12) | Owner's call; still not done |

## 10. Next step

When Q1–Q6 are answered, implement B7 in this order:
1. receipt-number generator and `CreateSale`;
2. `CancelSale`;
3. the endpoints;
4. the parity harness;
5. the concurrency tests;
6. regression.

Then write `docs/reports/B7_SALES_REPORT.md` and stop for review. No commit or push
without approval.
