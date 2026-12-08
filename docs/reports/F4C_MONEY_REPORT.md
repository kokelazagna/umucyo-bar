# F4c – Cash sessions, expenses, customers and debts (built 2026-12-08, D-090)

Status: **built 2026-12-08, accepted by the owner on 2026-12-08 (D-091). Committed `381406c`, pushed (D-092).**
Scope approved in D-079: F4 is delivered as F4a, F4b and F4c. That approval also fixed four points:
- expense categories are read-only;
- closing the cash shows a counted / expected / difference confirmation step;
- F4-1 (a lost answer on a money action) is handled by locking the form and reloading.

The owner then said "commit and go to next" (2026-12-08).

**No schema, API or business-rule change.** Every figure and every action goes through the accepted B4/B6 API (`/api/v1`). Pages are online only; offline comes with F7.

## 1. What was built

**Cash sessions:** `web.cash.*`, ability `cash.operate` (owner, manager, cashier).

`/cash` is the current session:
- opening, money in, money out and expected cash, plus a breakdown by kind (sales, debt payments, deposits, expenses, …);
- deposit and withdrawal dialogs, only for `cash.deposit_withdraw` (owner, manager);
- the **close dialog**: the counted amount gives a live preview of expected, counted and difference, labelled Matches, Over or Short. A difference needs a note: the server refuses it otherwise and the error shows under the field;
- with no open session: an empty state with the open button and the suggested opening amount (`suggested_opening`), using the shared POS open-session dialog;
- the history of past sessions (rows per page): opened and closed, cashier, expected, counted and a difference badge.

`/cash/sessions/{id}` is one session:
- status, six figures (counted and difference once closed), and a difference alert;
- the movements list (kind, description, method, amount), plus details and totals by kind;
- while the session is open, its deposit, withdrawal and close buttons.

**Expenses:** `web.expenses.index`, ability `expenses.manage` (owner, manager).
- The list filters by category and dates and shows the page total.
- The new-expense dialog takes:
  - a category, or **"Other"** with a name. The accepted `POST expenses` creates that category, and the category lists reload. Categories are otherwise read-only, as decided in D-079;
  - date (today by default, none in the future), description, amount and payment method.
- When cash is chosen, a **drawer note** shows what is in the till. If the till is short, the server refuses with `NOT_ENOUGH_CASH`, worded with the amount available.

**Customers and debts:** `web.customers.*`, ability `customers.manage` (owner, manager, cashier).

`/customers` is the list:
- search, status, and an "Owing only" switch;
- credit limit, amount owed and status;
- bulk deactivate/activate and the row toggle, only for `customers.toggle`. There is no delete.

`/customers/{id}` is one customer:
- figures: owes now, credit limit, credit still available;
- the open and paid debts (receipt, date, on credit, paid, remaining) and the payments received;
- a details form. Credit limit and status appear only for `customers.credit`;
- **Record payment** (`debts.pay`, hidden when nothing is owed). The server spreads the payment over the oldest debts, and the toast shows what is still owed;
- activate/deactivate (`customers.toggle`).

`/customers/{id}/statement` is the statement:
- a print layout (`x-layouts.print`) with a period form;
- opening balance, a ledger of debits and credits with a running balance, closing balance and the amount owed today;
- an alert if the API reports a `reconciliation_difference`.

**Navigation:** Cash sessions, Expenses and Customers and debts are now real links, no longer "Soon". A cashier's sidebar has no "Soon" item left.

## 2. Shared code

- `lib/action-form.js` (new) holds `bindActionForm`, used by every money dialog:
  - it locks the button and blocks Escape while the request runs;
  - it shows 422 field errors, with a clearer message where one is known;
  - on a **lost answer** (network failure or timeout) it says the action may have gone through and reloads the page data instead of letting the user resubmit (F4-1);
  - it closes the dialog on success.
- `lib/cash-drawer.js` (new) provides the drawer note ("In the till: …", "after this: …") and turns `NOT_ENOUGH_CASH` into words. Withdrawals, expenses and debt payments use it.
- `lib/list-page.js` has two new options:
  - `meta: (response) => …` reads paging from a nested object (the session movements sit under `transactions`);
  - `urlState: false` keeps a second list on the same page (customer debts and payments) out of the URL.
- CSS: `ub-cash-*`, `ub-customer-figures`, `ub-list-total`, `ub-statement*`, `ub-amount--in/out/owed`. `ub-invoice__scroll` lets a wide printed table scroll on a phone and stays visible when printed.

## 3. Fixes found during the review

- **Overflow at 375 px:**
  - customer page (394 px): the figures stack;
  - statement (535 px): the table scrolls in its own container;
  - purchase page and purchase invoice: the same two fixes. This bug came from F4b.
- **Tables scrolling inside their card at 1024 px:** customer debts, payments and session movements. Secondary columns are now hidden below 1280 px (`ub-hide-medium`), and the kind moves to a second line.
- **A new "Other" category did not appear** in the filter and dialog until reload. The category lists now reload after a save.
- **"Owed by customers" total removed from the list header.** No endpoint returns it for every role allowed on the page, so no figure is shown rather than an invented one.

## 4. Browser review (built-in browser, throwaway database `umucyo_f1_browser_test`, port 8001)

Checked as the owner at 1440 px:
- **Cash page:**
  - current session figures;
  - close preview "Difference (short) −400 RWF";
  - the server refused the close without a note, with the error under the field;
  - closed with a note; the toast said "Session closed. Short by 400 RWF" and the history shows Short;
  - reopened with 9,500 RWF proposed.
- **Cash movements:**
  - a 5,000 RWF deposit;
  - a 20,000 RWF withdrawal refused with "Not enough cash … 14,500 RWF";
  - the page of closed session #15.
- **Expenses:** an expense with "Other" saved, the new category shown, and the page total.
- **Customers:** a 2,500 RWF cash payment cleared two debts and part of a third; owes 14,500 RWF.
- **Statement:** 22 lines; the closing balance equals the amount owed today.

Widths 375, 768, 1024 and 1280 px: no page overflow after the fixes in §3. The dark theme was checked on the cash page.

**Not checked in the browser:** 320, 390 and 1920 px on the F4c pages; the dark theme on expenses and customers; an axe run on the F4c pages.

## 5. Tests

| Run | Result |
|---|---|
| `tests/Feature/Frontend/F4cMoneyPagesTest.php` (new) | **7 passed** (160 assertions). It covers: the role matrix for the six pages; guest redirect; another organization's session, customer and statement give 404; controls follow the abilities (deposit/withdrawal, credit fields, toggle, bulk, pay); list markers and no delete; navigation `aria-current`; nonce CSP and no inline code or `style=` |
| Full Laravel suite (`artisan test`) | 325 passed, 7 skipped, **1 failed**: `F2aPosSalesTest` expected a "Soon" link in a cashier's sidebar. Since F4c a cashier has none, so the assertion now checks there is none. Re-run of `tests/Feature/Frontend`: **86 passed** (1,144 assertions) |
| `tests/Browser/f1-flows.mjs` against port 8001 ("Soon" count updated to 5) | flows and keyboard **35/35**, matrix **80/80** |
| `pint --dirty` | clean (fixed the imports of the new test) |
| `npm run build` | passes |
| Legacy suites, other browser scripts | **not run**: no legacy file changed |

## 6. Open points

- The first full-suite run had the one F2a failure described in §5; only the Frontend folder was re-run after the fix, not the whole suite.
- Expense categories cannot be managed except by "Other". Managing them is a settings task for F6.
- The total owed by all customers needs an API addition if the owner wants it on the list.
