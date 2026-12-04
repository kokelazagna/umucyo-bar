# B6 – Customer statement: decision document

**Date:** 2026-12-04. **Status:** **decided** – Option A with an optional period, legacy page
fix later (D-026, P-026). Implemented in B6 as `GET /api/v1/customers/{id}/statement`.

Evidence: read-only inspection of `app/Controllers/customer_controller.php`,
`app/Models/customer_model.php`, `app/Views/customers/statement.php`,
`app/Services/debt_service.php`, `app/Services/sale_service.php` (`create_sale`,
`cancel_sale`), `app/Services/table_service.php` (settle on credit), the schema of
`customer_debts` / `debt_payments` / `customers`, and the row counts of the test copy
`umucyo_live1011_test` (32 debts, 16 payments, 0 payments linked to a debt).

## 1. What legacy does

`customer_statement` (`customer_controller.php:96-131`) calls three paged queries:

| Call | Returns | Used as |
|---|---|---|
| `get_customer_debts($id, $debtsPage, PER_PAGE)` | `['success','error','data','total']` | `$debts` |
| `get_customer_payments($id, $payPage, PER_PAGE)` | same wrapper | `$payments` |
| `get_customer_sales($id, $salesPage, PER_PAGE)['data']` | rows | `purchases` |

It then runs `foreach ($debts as $d)` and `foreach ($payments as $p)` over the **wrapper
arrays**, not over `['data']`. The loop sees four entries (`success`, `error`, `data`,
`total`), reads `$d['status']`, `$d['created_at']` and so on from booleans, nulls and
arrays, and builds a ledger from them. The view also gets `'debts' => $debts`, so the
"Credit sales" table iterates over the same wrapper.

**Result (verified from the code, not run in a browser this turn):** the "Debt statement"
and "Credit sales" tables are built from the wrapper entries, not from debt and payment
rows, for every customer (PHP warnings are expected, not checked). The "All purchases" table and the
summary cards (credit limit, current debt, available credit) are correct, because they
read `['data']` and `customers.current_debt` directly.

## 2. Why it is wrong (beyond the crash-like loop)

Even with `['data']` used, the intended design has two more defects:

1. **Paging per list.** Debts and payments are paged separately (`debts_page`,
   `pay_page`). A ledger built from one page of each is not a statement: the running
   balance on page 2 starts at 0 again and the two lists cover different periods.
2. **No opening balance and no period.** The running balance always starts at 0, so a
   statement for "this month" cannot be produced.

The legacy **intent** is clear from the code, and it is the baseline for this decision:

- debits = credit sales: one row per `customer_debts` row that is **not cancelled**,
  date `customer_debts.created_at`, type "Credit sale", reference `sales.receipt_no`,
  amount `original_amount`;
- credits = payments: one row per `debt_payments` row, date `paid_at`, type
  "Payment ({method})", reference = `reference` + `notes`, amount `amount`;
- sorted by date, then debits before credits on the same timestamp, then id;
- running balance = previous balance + debit − credit, starting at 0.

## 3. Tables that contribute

| Table | Role in the statement | Tenant scoping |
|---|---|---|
| `customers` | header, credit limit, `current_debt` (the authoritative total) | `organization_id` + customer id |
| `customer_debts` | debits (credit part of a sale), status open/partial/paid/cancelled | `organization_id`, `customer_id` |
| `sales` | receipt number and sale date of each debt; `cancelled_at` for cancelled debts | `organization_id`, joined on `sale_id` |
| `debt_payments` | credits; `customer_debt_id` is always NULL (customer-level payment) | `organization_id`, `customer_id` |

Not used: `payments` (money paid at the till during the sale, not debt), `cash_transactions`
(the till view of the same cash payments; using both would count cash twice).

## 4. Facts that shape the rule

- **Credit sales.** `create_sale` / table settle insert `customer_debts` with
  `original_amount = balance = credit part`, status `open`, and add it to
  `customers.current_debt`.
- **Payments.** `pay_customer_debt` allocates oldest debt first, updates each debt's
  `paid_amount`/`balance`/status, inserts **one** `debt_payments` row (no link to the
  debts it paid) and lowers `current_debt`.
- **Partial payments.** A debt moves open → partial → paid. The statement does not need
  the allocation: payments are credits against the customer, not against a debt.
- **Cancelled transactions.** `cancel_sale` refuses a credit sale that has any repayment
  (`paid_amount > 0`). So a cancelled debt always had **zero** payments, its balance is
  set to 0, and `current_debt` drops by `original_amount`. A cancelled debt therefore
  nets to zero; excluding it keeps the running balance correct.
- **Payments are never cancelled.** Legacy has no debt-payment reversal. Nothing to
  handle.
- **Reconciliation.** For every customer, Σ non-cancelled `original_amount` − Σ
  `debt_payments.amount` should equal `customers.current_debt`. (A max(0, …) clamp in
  `update_customer_debt` callers means they can differ only if the data was already
  inconsistent.)

## 5. Options

| | A. Fix to the legacy intent (recommended) | B. Show cancellations | C. Debt-by-debt view only |
|---|---|---|---|
| Debits | non-cancelled credit sales | **all** credit sales | — |
| Extra rows | — | a "Sale cancelled" credit on `sales.cancelled_at` for each cancelled debt | — |
| Credits | all payments | all payments | — |
| Closing balance | = `current_debt` | = `current_debt` | per-debt balances only |
| New rule invented? | no (legacy intent) | yes (a presentation rule) | drops the ledger |
| Risk | hides cancelled credit sales from the customer view (they stay visible in Sales) | more rows; needs a rule for the reversal date | the customer sees no payment history |

**Common to A and B (recommended in both):**

1. **One ledger over the full history**, not paged per list. Paging, if any, applies to
   the finished ledger rows.
2. **Optional period** `from`/`to`: opening balance = Σ debits − Σ credits strictly before
   `from` (same rule), shown as the first row "Opening balance". Without a period, the
   opening balance is 0.
3. **Dates:** debits on `customer_debts.created_at`, credits on `debt_payments.paid_at`,
   both in `Africa/Kigali`; ties: debit before credit, then id.
4. **Exact decimals** (bcmath), shown rounded to 0 decimals in RWF like legacy.
5. **Closing check:** the closing balance is compared with `customers.current_debt`; a
   difference is returned as a `reconciliation_difference` field (not hidden, not
   "corrected").
6. **Tenant isolation:** every query is scoped by the session organization; a foreign
   customer id answers 404 (B4 pattern); joins also match `organization_id`.
7. The "Credit sales" table (per debt: original, paid, balance, status) and "All
   purchases" are returned as separate lists, as the view intends.

## 6. Legacy app

The legacy page stays broken until someone fixes it. Fixing it is a legacy change in
`customer_controller.php` (not a protected file): use `['data']` and build the ledger
from unpaged queries. It is **not** required for B6 and is a separate owner decision
(listed in `B6_MONEY_DESIGN_PROPOSAL.md` §21).

## 7. Recommendation

**Option A**, with the common points 1–7. It implements what legacy was written to do,
invents no financial rule, and its closing balance equals `customers.current_debt`.

**Does it block B6?** Only the statement endpoint (`GET /customers/{id}/statement`).
Cash sessions, expenses, debt payments and supplier payments do not depend on it.
**`DECISIONS.md`:** yes, record the chosen option as a D-entry.

### Owner questions

1. Option A, B or C?
2. Period with opening balance: yes / no?
3. Fix the legacy page too (separate small legacy change): yes / later / no?
