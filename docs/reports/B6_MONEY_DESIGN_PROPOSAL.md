# B6 – Money: design proposal

**Date:** 2026-12-04. **Status:** **approved** ("Approve as recommended", D-026) and
**implemented** the same day: see `docs/reports/B6_MONEY_REPORT.md` (one change: deposits
and withdrawals take the session id in the URL, `/cash/sessions/{id}/deposits|withdrawals`).

Labels: **Verified** = read in the code or measured on the test copy
`umucyo_live1011_test`; **Proposed** = my design; **Owner** = needs a decision.

Companion document: `docs/reports/B6_CUSTOMER_STATEMENT_DECISION.md`.

---

## 1. Legacy files inspected (Verified)

| File | What matters for B6 |
|---|---|
| `app/Services/cash_service.php` | `get_open_cash_session`, `assert_cash_session_open`, `open_cash_session`, `record_cash_transaction`, `get_cash_summary`, `close_cash_session`, `deposit_cash`, `withdraw_cash`, transaction list |
| `app/Controllers/cash_controller.php` | roles, field checks and messages for open/close/deposit/withdraw, suggested opening balance |
| `app/Services/expense_service.php` | `resolve_or_create_expense_category`, `create_expense` |
| `app/Controllers/expense_controller.php`, `app/Models/expense_model.php`, `app/validators/expense_validator.php` | role, fields, `validate_expense`, `next_expense_code`, list filters |
| `app/Services/debt_service.php`, `app/Controllers/debt_controller.php` | `pay_customer_debt` (allocation), messages |
| `app/Controllers/customer_controller.php`, `app/Models/customer_model.php`, `app/Views/customers/statement.php` | statement defect |
| `app/Services/purchase_service.php` (`pay_purchase`, `record_purchase_payment`), `app/Models/purchase_model.php` (`update_purchase_payment`), `app/Controllers/purchase_controller.php` | supplier payments deferred from B5 |
| `app/Services/sale_service.php` (`create_sale`, `cancel_sale`), `app/Services/table_service.php` (settle), `app/Models/sale_model.php` | credit sales create debts; cancel writes `refund/out` (B7 consumers of `CashLedger`) |
| `app/Services/sync_service.php` (`expense_create`) | offline expenses (B10 consumer) |
| `app/validators/settings_validator.php` | `validate_withdrawal_reason` |
| `app/Models/report_model.php:177` | cash session report reads `cash_transactions` |
| Schema `platform/database/schema/mariadb-schema.sql` | `cash_sessions`, `cash_transactions`, `customer_debts`, `debt_payments`, `expenses`, `expense_categories` |
| Laravel B2 | models `CashSession` (PreventsDeletion), `CashTransaction` (AppendOnly), `CustomerDebt` (PreventsDeletion), `DebtPayment` (AppendOnly), `Expense` (AppendOnly), `ExpenseCategory`; enums `CashTransactionType`, `CashDirection`, `DebtStatus`, `PaymentMethod`, `SessionStatus` |

Test copy (Verified, 2026-12-04): 17 sessions (1 open; no organization with two open
sessions), 128 cash transactions (every type present, each with its fixed direction),
32 debts, 16 debt payments (**0** with `customer_debt_id`), 48 expenses.

## 2. Cash session workflow

**Legacy (Verified):**

- **Open** (`cash/open`, manager or cashier): `opening_balance` numeric 0..1,000,000,000
  else "Enter the opening cash balance (0 or more)." Service: < 0 → "Opening balance
  cannot be negative."; an open session of **this organization** exists → "A cash
  session is already open. Close it first."; insert `round(opening,2)`, status open,
  `opened_by`; audit `cash_session_open` "Opening balance {n} RWF".
- `get_open_cash_session` is **already organization-scoped** (`WHERE status='open' AND
  organization_id=?`). W18's "one open session per organization" is the legacy rule
  today, but it is enforced **without a lock or a unique key**: two simultaneous opens
  can both pass the check.
- **Suggested opening** = `counted_closing` of the last closed session.
- **Close** (`cash/close`, manager or cashier, by session `id`): `counted` numeric ≥ 0
  else "Enter the cash you counted in the drawer."; notes > 255 → "The note is too long
  (maximum 255 characters)."; service in one transaction with the session `FOR UPDATE`:
  not open → "This cash session is not open."; variance = round(counted − expected, 2);
  |variance| > 0.009 with empty note → "The counted cash differs from the expected cash
  by {n} RWF. Enter a note explaining the difference."; update closed_by, closed_at,
  expected_closing, counted_closing, variance, status closed, notes; audit
  `cash_session_close` "Expected {n}, counted {n}, variance {n}".

**Proposed (Laravel):** identical rules and messages. Open locks the organization row
(`organizations … FOR UPDATE`) before checking for an open session, so two opens of one
organization are serialized. Close locks the session row.

## 3. Movement types (Verified, unchanged)

Exactly the 7 enum values, each with a **fixed** direction. `CashLedger` derives the
direction from the type; callers cannot choose it.

| `txn_type` | direction | Written by | Phase |
|---|---|---|---|
| `sale` | in | POS sale, table settle (cash part) | B7 |
| `debt_payment` | in | cash debt payment | **B6** |
| `deposit` | in | cash deposit | **B6** |
| `supplier_payment` | out | cash supplier payment | **B6** |
| `expense` | out | cash expense | **B6** |
| `owner_withdrawal` | out | owner withdrawal | **B6** |
| `refund` | out | cancel of a sale paid in cash | B7 |

No new type is invented.

## 4. Reconciliation formula (Verified, unchanged)

```
in       = Σ amount where txn_type ∈ {sale, debt_payment, deposit}
out      = Σ amount where txn_type ∈ {supplier_payment, expense, owner_withdrawal, refund}
expected = round(opening_balance + in − out, 2)
variance = round(counted − expected, 2);  |variance| > 0.009 ⇒ note required
```

Legacy groups by `txn_type`, not by the `direction` column. Laravel keeps grouping by
type (the two are always consistent, Verified on the test copy). Laravel computes with
bcmath on the DECIMAL(15,2) strings, so `expected` is exact; with two-decimal amounts,
"|variance| > 0.009" means "variance ≠ 0.00". The legacy float sum gives the same
result for all realistic totals; the parity run and a vector test (like B5's WAC
vectors) will prove it.

The "Not enough cash" check (`amount > expected + 0.009`) is used by supplier payments,
expenses and withdrawals; deposits and debt payments have no limit.

## 5. Expense workflow

**Legacy (Verified):** role manager (owner). Fields `category_id` (or `__other__` +
`category_other`), `description`, `amount`, `payment_method`, `expense_date`.

1. `__other__` → `resolve_or_create_expense_category`: name 2–80 chars else "Type the
   category name (2 to 80 characters)."; found case-insensitively in the organization, or
   **created immediately** (before the expense is validated) with audit
   `expense_category_create` "{name} (added from the expense form)".
2. `validate_expense`, every error collected: "Choose an expense category.",
   "Description is required (3 to 255 characters).", "Amount must be a number greater
   than 0." (also > 1e9), "Choose a payment method.", "Expense date is not valid." /
   "Expense date cannot be in the future."
3. `create_expense` in one transaction: cash needs an open session ("Open a cash session
   first: cash expenses are paid from the till.") and enough cash ("Not enough cash in
   the drawer. Expected cash is {n} RWF."); insert with `EXP-####` (global sequence),
   `cash_session_id` = the open session **for any method** when one is open; cash →
   `expense/out` with the description; audit `expense_create` "{n} RWF: {description}".
   Flash "Expense recorded."
4. **Legacy tenant defect (Verified in code, not exploited):** the online path never
   checks that `category_id` belongs to the organization; the FK accepts another
   organization's category. The offline path (`sync_service.php:294`) does check it.

**Proposed:** same rules and messages. Differences: a foreign or unknown category →
"Choose an expense category."; a typed category is created inside the expense
transaction, so a failed expense leaves no new category (same choice as B5 suppliers).

## 6. Customer debt workflow

**Legacy (Verified):** debts are created only by credit sales (B7): `customer_debts`
(original = balance = credit part, status open) and `customers.current_debt` += credit.
`cancel_sale` refuses a debt with any repayment; otherwise sets the debt cancelled,
balance 0, and lowers `current_debt` by `original_amount` (B7).

B6 owns **paying** debts (`debt/pay`) and reading them (customer debt list, statement).

## 7. Payment allocation (Verified, unchanged)

`pay_customer_debt(customer, amount, method, reference, notes)`:

1. amount = round(amount, 2); ≤ 0 → "Payment amount must be greater than 0."; method ∉
   {cash, mobile_money, bank} → "Choose a payment method."
2. Legacy checks the cash session **before** the transaction: cash without a session →
   "Open a cash session first: cash received must be recorded in the till."
3. Transaction: customer `FOR UPDATE` ("Customer not found."); debts with status open or
   partial `FOR UPDATE ORDER BY id`; owed = Σ balance; owed ≤ 0 → "This customer has no
   outstanding debt."; amount > owed + 0.009 → "The payment ({n} RWF) is more than the
   customer owes ({n} RWF)."
4. **Oldest first:** for each debt, pay = min(left, balance); paid += pay; balance −=
   pay; balance ≤ 0.009 → status paid, balance 0; else partial. Stop when nothing is
   left. No overpayment possible.
5. One `debt_payments` row: `customer_debt_id` **NULL**, `cash_session_id` = the open
   session **even for mobile money / bank**, reference and notes NULL when empty,
   `received_by`.
6. `current_debt` = max(0, current − amount).
7. Cash → `debt_payment/in`, reference `customer`/id, "Debt payment from {name}".
8. Audit `debt_payment` "{name}: {n} RWF by {method}". Flash "Payment of {rwf}
   recorded. Remaining debt: {rwf}."

**Proposed:** identical, with the session check moved inside the transaction (§13) and
exact decimals. Keep `customer_debt_id` NULL and `cash_session_id` as legacy (§21 O-6).

## 8. Supplier payment workflow (deferred from B5)

**Legacy (Verified):** role manager or stock_manager.

- `pay_purchase(id, amount, method)`: transaction, purchase `FOR UPDATE`; cancelled →
  "Cannot pay a cancelled purchase." (pending **and** confirmed purchases can be paid).
- `record_purchase_payment`: amount = round(amount,2) ≤ 0 → "Payment amount must be
  greater than 0."; paid + amount > total → "Payment is more than the outstanding
  balance."; cash → open session ("Open a cash session first: cash paid to a supplier
  must come out of the till.") and enough cash ("Not enough cash in the drawer…");
  `UPDATE purchases SET amount_paid, balance`; cash → `supplier_payment/out`
  "Supplier payment {ref}"; audit `supplier_payment` "{ref}: {n} RWF by {method}".
- Controller: "Enter a payment amount greater than 0.", "Choose a payment method.", flash
  "Payment of {rwf} recorded."
- `create_purchase` calls the same function when `amount_paid > 0`, inside the purchase
  transaction.
- **Mobile money and bank payments leave no payment row**: only `purchases.amount_paid`
  and the audit log record them. There is no `supplier_payments` table.
- Cancelling a purchase does **not** reverse its payments (B5 report §19).

**Proposed:** `POST /purchases/{id}/pay`, and lift the B5 refusal
(`PurchaseInput::PAYMENT_DEFERRED`) so `amount_paid > 0` at creation runs the same
`RecordSupplierPayment` inside `CreatePurchase`. All three methods, as legacy (§21 O-3).

## 9. CashLedger architecture (Proposed)

`app/Services/CashLedger.php`, the only writer of `cash_transactions` and the only reader
of the reconciliation figures. Used by B6 Actions now and by B7 (sale, refund) and B10
(sync) later.

```php
final class CashLedger
{
    public const IN  = ['sale', 'debt_payment', 'deposit'];
    public const OUT = ['supplier_payment', 'expense', 'owner_withdrawal', 'refund'];

    /** The organization's open session, locked FOR UPDATE (call inside a transaction), or null. */
    public function lockOpenSession(): ?CashSession;

    /** Same, or a 422 with the caller's message when none is open. */
    public function requireOpenSession(string $message): CashSession;

    /** opening, in, out, expected and per-type totals as exact decimal strings. */
    public function summary(CashSession $session): CashSummary;

    /** 422 "Not enough cash in the drawer. Expected cash is {n} RWF." when amount > expected + 0.009. */
    public function assertCashAvailable(CashSession $session, string $amount): void;

    /** Append one row; direction from the type; amount > 0, rounded to 2; session must be open. */
    public function record(CashSession $session, CashTransactionType $type, string $amount,
                           ?string $referenceType, ?int $referenceId, ?string $description): CashTransaction;
}
```

Rules: exact decimals through `Money`; the session row is locked before a summary is
used for a decision; `cash_transactions` stays append-only (B2 guard); no update or
delete path exists. `CashSummary` is a small read-only value object.

## 10. Endpoints (Proposed)

All under `/api/v1`, Sanctum session + `tenant` middleware, `can:<ability>` before
validation (legacy `require_role` order), Policies for record ownership, `FindsRouteRecord`
404 for foreign/unknown ids before validation, legacy messages word for word, `RowResource`
without `organization_id`. Errors: 401 unauthenticated, 403 role or suspended, 404
foreign/unknown id, 419 CSRF, 422 validation/business rule (`errors.<field>[]`).

| # | Method, URI | Ability (roles) | Fields | Validation / rules | Response | Transaction, locks | Audit |
|---|---|---|---|---|---|---|---|
| 1 | GET `/cash/sessions` | `cash.operate` (manager, cashier) | `page`, `per_page` | — | paged history, newest first | read | — |
| 2 | GET `/cash/sessions/current` | `cash.operate` | — | — | open session + summary, or `null` + suggested opening | read | — |
| 3 | GET `/cash/sessions/{id}` | `cash.operate` | `page` | session of this org | session, summary, transactions (id DESC) | read | — |
| 4 | POST `/cash/sessions` | `cash.operate` | `opening_balance` | numeric 0..1e9; no open session | 201 session | org row → insert | `cash_session_open` |
| 5 | POST `/cash/sessions/{id}/close` | `cash.operate` | `counted`, `notes` | numeric ≥ 0; notes ≤ 255; open; note if variance | 200 session | session FOR UPDATE | `cash_session_close` |
| 6 | POST `/cash/deposits` | `cash.deposit_withdraw` (manager) | `amount`, `description` | amount > 0; description default "Cash deposit", ≤ 255 | 201 transaction | session FOR UPDATE → insert | `cash_deposit` |
| 7 | POST `/cash/withdrawals` | `cash.deposit_withdraw` | `amount`, `description` | amount > 0; reason 3–255; amount ≤ expected + 0.009 | 201 transaction | session FOR UPDATE → summary → insert | `owner_withdrawal` |
| 8 | GET `/expenses` | `expenses.manage` (manager) | `category`, `from`, `to`, `page` | legacy filters | paged list + page total | read | — |
| 9 | GET `/expense-categories` | `expenses.manage` | — | active categories of the org | list | read | — |
| 10 | POST `/expenses` | `expenses.manage` | `category_id` or `__other__` + `category_other`, `description`, `amount`, `payment_method`, `expense_date` | §5 | 201 expense | (category) → session FOR UPDATE → insert → cash out | `expense_category_create`?, `expense_create` |
| 11 | POST `/customers/{id}/payments` | `debts.pay` (manager, cashier) | `amount`, `payment_method`, `reference` (≤ 60), `notes` (≤ 255) | §7 | 201 payment + `remaining` | customer → debts (id) → session | `debt_payment` |
| 12 | GET `/customers/{id}/debts` | `customers.manage` (manager, cashier) | `page` | — | per-debt list (receipt, date, original, paid, balance, status) | read | — |
| 13 | GET `/customers/{id}/payments` | `customers.manage` | `page` | — | payments list | read | — |
| 14 | GET `/customers/{id}/statement` | `customers.manage` | `from`, `to` | **Owner decision first** | ledger + opening/closing + reconciliation difference | read | — |
| 15 | POST `/purchases/{id}/pay` | `purchases.manage` (manager, stock_manager) | `amount`, `payment_method` | §8 | 200 purchase | purchase FOR UPDATE → session FOR UPDATE | `supplier_payment` |
| 16 | POST `/purchases` (changed) | `purchases.manage` | `amount_paid` > 0 now allowed | §8 | 201 purchase | purchase insert → session FOR UPDATE | `purchase_create`, `supplier_payment` |

Owner is always allowed (B3 matrix). Tenant checks on every row: §16.

## 11. Actions and Services (Proposed)

| Class | Purpose |
|---|---|
| `Services/CashLedger`, `Support/Cash/CashSummary` | §9 |
| `Actions/Cash/OpenCashSession`, `CloseCashSession`, `DepositCash`, `WithdrawCash` | §2, §4 |
| `Actions/Expenses/CreateExpense` (+ `Support/Expenses/ExpenseInput`) | §5 |
| `Actions/Debts/PayCustomerDebt` (+ `Support/Debts/DebtAllocator`, pure, unit-tested) | §7 |
| `Actions/Purchasing/RecordSupplierPayment` (called by `PayPurchase` and `CreatePurchase`) | §8 |
| `Reports/CustomerStatement` (after the owner decision) | statement |
| Form Requests / Input classes for each POST, policies `CashSessionPolicy`, `ExpensePolicy`, reuse `CustomerPolicy`, `PurchasePolicy` | |

No change to `StockLedger` or `CostingService`.

## 12. DB impact

**No schema change is required for B6** (Proposed). All columns and enum values exist.

Optional, each needs owner approval and a verified backup, applied only to the copies:

- **O-DB1:** a database guard for "one open session per organization" (for example a
  generated column `open_guard = IF(status='open', 1, NULL)` + UNIQUE
  `(organization_id, open_guard)`). It also protects legacy writes. Not needed for Laravel
  correctness (the organization row lock is enough), so I recommend **not now**.
- **O-DB2:** a `supplier_payments` table to record non-cash supplier payments. A new
  business record → not now; parity keeps legacy's shape.

## 13. Transaction boundaries (Proposed)

One workflow = one `DB::transaction`, including the audit row:

- open, close, deposit, withdrawal, expense (incl. typed category), debt payment,
  supplier payment, purchase create with payment.
- Differences from legacy (all safer, same serial results): deposit and withdrawal get a
  transaction (legacy has none); the debt-payment session check moves inside the
  transaction; the cash session is locked before any "enough cash" decision (legacy
  reads the summary without a lock → two simultaneous outs can overdraw the till).

## 14. Lock order (Proposed)

Always in this order, skipping what a workflow does not touch:

1. `organizations` row (only when opening a session)
2. the document: `purchases` / `customers` (later `sales`, B7)
3. `products` by id (B5/B7)
4. `customer_debts` by id
5. the open `cash_sessions` row — **always last**

Close locks only the session. Deposit, withdrawal and expense lock only the session (and
nothing else). Tests assert the order with `DB::listen`, as in B5.

## 15. Role matrix (Verified legacy, existing B3 abilities, no change)

| Action | owner | manager | cashier | stock_manager |
|---|---|---|---|---|
| view / open / close session | ✓ | ✓ | ✓ | – |
| deposit, owner withdrawal | ✓ | ✓ | – | – |
| expenses (list, create) | ✓ | ✓ | – | – |
| pay customer debt | ✓ | ✓ | ✓ | – |
| customer debts / payments / statement | ✓ | ✓ | ✓ | – |
| pay supplier (any method, incl. cash from the till) | ✓ | ✓ | – | ✓ |

Note (Verified): a stock manager can pay a supplier **in cash from the till** without
being allowed to open or see the cash session. That is legacy behaviour; kept for parity,
flagged in §21 O-9.

## 16. Tenant checks (Proposed)

- Organization only from the session (`tenant` middleware); never from input.
- Every read and lock filters `organization_id` (B2 global scope + explicit `where` on
  `lockForUpdate` queries); joins match `organization_id`.
- Foreign or unknown session, customer, purchase → 404; foreign expense category →
  422 "Choose an expense category."
- `CashLedger` finds the session of the current organization only; a session of another
  organization can never receive a movement.
- Cross-tenant tests for every endpoint (read, write, lock) with two organizations, as in
  B4/B5.

## 17. Audit events (Verified legacy actions, same wording)

`cash_session_open`, `cash_session_close`, `cash_deposit`, `owner_withdrawal`,
`expense_category_create`, `expense_create`, `debt_payment`, `supplier_payment`. Written
through `AuditLogger` inside the workflow transaction. Amounts formatted like
`number_format($x, 0)` (half away from zero).

## 18. Parity scenario (Proposed)

`tests/parity/money_scenario.json`, run by `tests/legacy_money_reference.php` through the
real legacy controllers (`legacy_action_runner.php`, reference generated on PHP 8.2) and
by a Laravel `MoneyParityTest`. Setup inside a fresh organization: customers, a supplier,
products; **credit debts are seeded by real legacy credit sales** in the reference run
and by identical SQL-equivalent fixtures in Laravel only if B7 is absent (Owner: §21
O-11).

Steps (about 45), each recording outcome + messages; end-state snapshot of
`cash_sessions`, `cash_transactions`, `expenses`, `expense_categories`,
`customer_debts`, `debt_payments`, `customers.current_debt`, `purchases` payment columns
and `audit_logs`:

1. role refusals: stock_manager opens a session (403), cashier deposits (403), cashier
   creates an expense (403), cashier pays a supplier (403);
2. cash expense without a session (rejected), deposit without a session (rejected);
3. open with −1 / "abc" (rejected), open 10,000 (accepted), second open (rejected);
4. deposit 0 (rejected), deposit 5,000 (accepted, default description);
5. withdrawal with a 2-char reason (rejected), withdrawal 1,000,000 (not enough cash),
   withdrawal 2,000 (accepted);
6. expenses: every validation error at once; future date; typed new category; existing
   category by typed name (case-insensitive); cash 3,000; mobile money 1,500 (no cash
   row, session id stored); too much cash (rejected);
7. supplier payments: on a cancelled purchase (rejected), 0, more than the balance,
   cash without enough cash, cash 1,000, bank 500, mobile money for the rest; purchase
   created with amount paid in cash;
8. debt payments: no debt, over the owed amount, 0, bad method, partial payment over two
   debts (oldest first), exact payoff, mobile money payment (session id kept);
9. close: wrong counted value (rejected), variance without a note (rejected), variance
   with a note (accepted), close again (rejected); a cash expense after closing
   (rejected);
10. second session: suggested opening = last counted.

## 19. Known legacy differences (Proposed, each to approve as "deliberate")

| # | Difference | Why | Effect on figures |
|---|---|---|---|
| M1 | Session open serialized by an organization row lock | prevents two open sessions | none |
| M2 | Session locked before any "enough cash" check (withdrawal, expense, supplier) | prevents overdrawing the till under concurrency | none serially |
| M3 | Debt-payment session check inside the transaction | same race | none serially |
| M4 | Deposit and withdrawal in one transaction with their audit row | no half-written workflow | none |
| M5 | Foreign/unknown expense category → 422 | legacy tenant defect (§5) | none for valid input |
| M6 | Typed expense category created inside the expense transaction | a failed expense leaves no category | legacy keeps the category |
| M7 | Foreign/unknown session, customer, purchase → 404 | B4/B5 pattern | none |
| M8 | Exact decimals (bcmath) | no float drift | equal on all parity vectors (to be proven) |

Kept as legacy (not "fixed"): grouping by `txn_type`; `debt_payments.customer_debt_id`
NULL; `cash_session_id` stored on non-cash debt payments and expenses; global `EXP-####`
sequence; non-cash supplier payments without a payment row; cancel of a purchase does not
reverse payments; stock manager may pay a supplier in cash.

## 20. Customer statement recommendation

See `B6_CUSTOMER_STATEMENT_DECISION.md`. Recommendation: **Option A** — the legacy
intent (non-cancelled credit sales as debits, all payments as credits, date → debit
before credit → id), over the full history, optional period with an opening balance,
exact decimals, closing balance checked against `customers.current_debt`. Only endpoint
14 waits for it.

## 21. Outstanding owner decisions

### 21.1 B5 items (B5 report §18–19)

| # | Issue | Legacy | Laravel now | Choices | Risks | Recommendation | Blocks B6? | `DECISIONS.md`? |
|---|---|---|---|---|---|---|---|---|
| B5-1 | Stock adjustment crash | `stock_controller.php` misses `sale_model.php` → fatal, rolled back; since v2.2 `f1d0961`; live DB has 0 adjustments | works (B5) | (a) add one `require_once` in legacy; (b) leave broken until Laravel takes over | (a) small legacy change, needs a manual test; (b) users cannot adjust stock in legacy | **(a)**, as a separate small legacy change with the reference/acceptance suites re-run | no | yes (D-entry) |
| B5-2 | Purchase cancel crash | `purchase_controller.php` misses `supplier_validator.php` | works | same as B5-1 | same | **(a)** | no | yes |
| B5-3 | PHP 8.2 vs 8.4 rounding | PHP 8.4 dropped `round()` pre-rounding: legacy WAC differs on edge values under 8.4 | exact bcmath = legacy on PHP 8.2 (6,000 vectors) | (a) keep PHP 8.2 as the only legacy writer; (b) allow legacy on 8.4 | (b) legacy writes slightly different costs | **(a)**: legacy writes only from the PHP 8.2 Apache (port 80); the 8.4 Apache stays for Laravel | no | yes |
| B5-4 | Non-cash supplier payments | supported, no payment row | refused (all methods) until B6 | (a) build all methods in B6; (b) cash only | (b) diverges from legacy | **(a)** (§8) | it is B6 scope | yes (confirm) |
| B5-5 | Line totals use the unrounded cost | `qty × cost` before rounding the stored `unit_cost` | copied | keep / change | change alters totals | **keep** | no | no |
| B5-6 | Global PUR/SUP sequences | numbers shared across organizations (global UNIQUE) | copied | keep until migration 004 (per-org uniques) | none now | **keep** | no | already noted |
| B5-7 | `purchase_price` = cost per base unit | last confirmed cost of one bottle/can | copied | keep / change | change alters a field other screens read | **keep** | no | no |
| B5-8 | Cancel does not reverse payments | supplier money stays "paid" on a cancelled purchase | copied (payments arrive in B6) | (a) keep; (b) reverse cash (`refund`? no supplier type exists) | (b) needs a new rule/type → not allowed | **keep** for parity; record as a known business gap | no | yes (known gap) |
| B5-9 | Seven deliberate differences (B5 report §3) | — | implemented | accept / revert some | — | **accept** (already accepted with B5) | no | already recorded |
| B5-10 | 9 reversal averages off by 0.0001 | legacy float result on PHP 8.2 | exact | keep exact | 0.0001 cost difference on 9 of 200,000 vectors | **keep exact** | no | yes (note) |
| B5-11 | B7 must reuse `StockLedger`/`CostingService` | — | services exist | — | duplicated logic | **rule for B7** | no | yes (rule) |
| B5-12 | Parity organizations in the test DB (39–43, 50–53) | — | — | keep / delete on the disposable copy | none | **keep** (deleting needs approval and is not useful) | no | no |

### 21.2 B6 decisions

| # | Question | Recommendation | Blocks |
|---|---|---|---|
| O-1 | Customer statement option (A/B/C), period, legacy fix | A, with period; legacy fix later | endpoint 14 only |
| O-2 | Accept deliberate differences M1–M8 | accept | B6 start |
| O-3 | Supplier payments: all three methods, pending and confirmed purchases | yes (legacy) | supplier payments |
| O-4 | One open session: Laravel lock only (no DB guard O-DB1) | lock only | no |
| O-5 | No schema change in B6 (O-DB1, O-DB2 later) | yes | no |
| O-6 | Keep `customer_debt_id` NULL and `cash_session_id` on non-cash rows | keep (parity; nothing reads them) | debt payments |
| O-7 | Keep the summary grouped by `txn_type` | keep | no |
| O-8 | Keep the global `EXP-####` sequence until migration 004 | keep | no |
| O-9 | Stock manager may pay a supplier in cash from the till | keep for parity; review in B11 | no |
| O-10 | Fix the legacy expense category tenant gap (§5) in legacy too | yes, separate small legacy change | no |
| O-11 | Parity debts: B6 seeds credit debts with fixtures (no sale endpoint until B7) | fixtures in Laravel, real legacy credit sales in the reference | debt parity |
| O-12 | Push B2–B5 + docs (the prompt both asks to push and forbids it) | owner decides | no |

## Order of work after approval (Proposed)

1. `CashLedger` + summary vector test; 2. sessions (open/close/list/show);
3. deposits/withdrawals; 4. supplier payments (pay + amount paid at creation);
5. expenses; 6. debt payments + lists; 7. statement (after O-1);
8. parity scenario and reference (PHP 8.2), cross-tenant, role, lock-order, rollback and
duplicate-submission tests; 9. B6 report, docs, stop for review.
