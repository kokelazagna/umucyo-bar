# F4 – Products, inventory, purchasing, suppliers, customers and debts, expenses, cash sessions: proposal

**Date:** 2026-12-08 · **Branch:** `phase-4-b1-laravel-foundation` · **Status:** proposal (D-078),
waiting for approval. Nothing built.
**Roadmap:** `F0_F8_FRONTEND_ASSESSMENT.md` §8: F4 is "Inventory, purchasing, suppliers,
customers and debts, expenses, cash sessions". As the owner put it on 2026-12-08, products are
part of it. It builds on F0 (list toolbar, tables, forms, modals; the P-073 Shopify-like inventory
pattern), F1 (shell, `api-form.js`), F2 (sales, cash-session dialog) and F3 (dashboard).

## 1. Goal

The back-office screens that keep the bar running:
- products, units and categories;
- stock levels, adjustments and movements;
- suppliers and purchases (draft → confirm → pay or cancel);
- the cash session from opening to the counted close, with deposits and withdrawals;
- expenses;
- customers and their debts (statement and payments).

The seven "Soon" items under **Stock** and **Money** in the sidebar become live pages.

**No API, schema, ability or business-rule change.** Every screen uses only the accepted
`/api/v1` endpoints of B4, B5, B6 and B13. Stock, costs, cash and debts are decided by the server
and shown as it answers.

## 2. Verified inputs (accepted API, checked 2026-12-08)

| Module | Endpoints | Ability (roles besides owner) | Facts |
|---|---|---|---|
| Categories | `GET/POST categories`, `GET/PUT categories/{id}`, `POST …/toggle` | `catalog.manage` (manager, stock manager) | name, description; deactivated, never deleted |
| Products | `GET products?q=&category=&status=&low=&page=`, `POST`, `GET/PUT products/{id}`, `POST …/toggle` | `catalog.manage` | name, category, brand, barcode, base unit, purchase price, selling price, minimum stock, expiry date, status, selling units (`units[]`); the list includes units and stock; `low=1` filters stock ≤ minimum |
| Unit conversion and price history | `PUT product-units/{id}/conversion {factor 1–1000, price, reason}`, `GET product-units/history` | `settings.manage` (manager) | Changes a pack or crate factor and its price, and keeps the history |
| Suppliers | `GET/POST suppliers`, `GET/PUT suppliers/{id}`, `GET …/history`, `POST …/toggle` | `catalog.manage` | name, business name, phone, e-mail, address, status; history = their purchases and payments |
| Stock | `GET stock/movements?product=&type=`, `GET stock/adjustments?type=`, `POST stock/adjustments {product_id, unit_id, quantity, type, direction, reason}` | `stock.manage` (manager, stock manager) | Every change writes a movement with the resulting balance; stock never goes below zero (server) |
| Purchases | `GET purchases?q=&supplier=&status=pending\|confirmed\|cancelled`, `POST purchases {supplier, date, notes, payment_method, amount_paid, items[{product_id, unit_id, quantity, unit_cost}]}`, `GET purchases/{id}`, `POST …/confirm`, `POST …/cancel`, `POST …/pay {amount, payment_method, reference}` | `purchases.manage` (manager, stock manager) | Draft → confirmed (stock in, weighted average cost) → cancelling reverses it; never deleted; a cash payment goes through the cash ledger (B6) |
| Cash sessions | `GET cash/sessions`, `GET cash/sessions/current` (with the expected-cash summary), `POST cash/sessions {opening_balance}`, `GET cash/sessions/{id}`, `POST …/close {counted, notes}` | `cash.operate` (manager, cashier) | Expected = opening + in − out; close records counted against expected |
| Deposits and withdrawals | `POST cash/sessions/{id}/deposits`, `…/withdrawals {amount, description}` | `cash.deposit_withdraw` (manager) | A withdrawal needs a reason of 3–255 characters |
| Expenses | `GET expenses?category=&…`, `POST expenses {category_id, description, amount, payment_method, expense_date}`, `GET expense-categories` | `expenses.manage` (manager) | A cash expense goes through the cash ledger; **expense categories can only be read** (no create API) |
| Customers | `GET/POST customers`, `GET/PUT customers/{id}`; `POST …/toggle` | `customers.manage` (manager, cashier); toggle and credit fields `customers.toggle`, `customers.credit` (manager) | full name, phone, address; credit limit and status for managers only |
| Debts | `GET customers/{id}/debts`, `…/payments`, `…/statement`; `POST customers/{id}/payments {amount, method, reference, notes}` | read `customers.manage`; pay `debts.pay` (manager, cashier) | Payment methods cash, Mobile Money, bank, card; a cash payment goes into the open session |

Legacy screens covered (`SCREEN_INVENTORY.md`): `products/{index,form}`, `categories/index`,
`stock/{index,adjust,adjustments}`, `purchases/{index,create,show}`, `suppliers/{index,form,history}`,
`cash/{index,session}`, `expenses/{index,create}`, `customers/{index,form,statement}`. The unit
conversion part of `settings/index` is placed on the product page for managers. Areas and tables
stay in F6.

## 3. Pages (`routes/web.php`, `auth` + `tenant` + the page's ability; names `web.*`)

| Page | Route | Ability |
|---|---|---|
| Products list (search, category, status, low stock) | `/products` | `catalog.manage` |
| New and edit product (details, prices, selling units; unit conversion and history for managers) | `/products/new`, `/products/{id}` | `catalog.manage` |
| Categories (list with add, edit and deactivate in a dialog) | `/products/categories` | `catalog.manage` |
| Inventory: stock levels, movements, adjustments, new adjustment dialog | `/inventory` (tabs: Stock, Movements, Adjustments) | `stock.manage` |
| Purchases list | `/purchases` | `purchases.manage` |
| New purchase (supplier, date, lines with product, unit, quantity, unit cost; amount paid now) | `/purchases/new` | `purchases.manage` |
| Purchase detail: confirm, cancel (reason), record a payment, print | `/purchases/{id}` | `purchases.manage` |
| Suppliers list, supplier page with details, edit and history | `/suppliers`, `/suppliers/{id}` | `catalog.manage` |
| Cash: current session (summary, movements, deposit and withdrawal for managers, **close with the counted amount**) and past sessions | `/cash`, `/cash/sessions/{id}` | `cash.operate` |
| Expenses list and new expense dialog | `/expenses` | `expenses.manage` |
| Customers list (search, owing only), customer page (details, edit, debts, payments, statement, **record a payment**) | `/customers`, `/customers/{id}` | `customers.manage` |

## 4. Screen design (P-073: Shopify-like lists, Stripe-like money)

- **Lists:**
  - a filter bar with search, chips and a status select;
  - a data table with sticky headers, aligned numbers and statuses in words;
  - pagination (the API's `per_page`);
  - filters kept in the URL;
  - an empty state that offers the first action;
  - on phones, secondary columns give way (as in F2a).
- **Forms:**
  - `x-ui.field` with the server's 422 messages on each field;
  - money inputs in RWF;
  - one save button with a duplicate-submit lock;
  - a "Changes saved" toast;
  - leaving a changed form asks first.
- **Stock in base units, always:** every quantity says its unit ("24 bottle"). Pack and crate quantities show their conversion ("2 crate = 24 bottle"), and low and out-of-stock rows carry a badge in words.
- **Purchases:**
  - A purchase line picks a product, then one of its units, and shows the line total as a preview.
  - The server computes the total and stock, and the page shows the saved purchase.
  - **Confirm** says what happens ("adds 24 bottle of Primus to stock"). **Cancel** asks for a reason and says the stock goes back.
  - Neither can be undone, so both are confirmation dialogs.
- **Cash session:**
  - opening balance, cash in, cash out and **expected cash**, as the server summarises them;
  - the session's movements;
  - a **Close session** dialog: count the drawer, then see counted, expected and the difference (over/short in words) before confirming.
- **Customer:**
  - balance owed and credit limit (manager);
  - debts with their sale and status, and payments;
  - the **statement** (print-friendly);
  - **Record payment** (amount ≤ owed, method, reference).
  - **Finding F4-1:** the debt-payment API takes no `client_id`, so unlike POS checkout and tab settle it is not idempotent. The page locks the button while saving. If the answer is lost, it does not retry by itself: it reloads the balance and payments and asks the person to check before paying again. Purchase payments, deposits, withdrawals and expenses are in the same position.
- **Permissions in the page:** fields and buttons a role may not use are not rendered (`@can`), for example a cashier sees no credit limit field and no deposit or withdrawal. The API checks every call again.

## 5. Security, money and tenancy

- Data only through `/api/v1` with the session cookie (P-070); the organization comes from the session; another organization's id is a 404 page (as in F2).
- Money shown as the server answers. Previews (purchase line totals, close difference) are marked as previews and are recomputed by the server.
- No delete anywhere: records are deactivated or cancelled, as the backend allows.
- Feature tests per page:
  - roles;
  - fields per ability (credit limit, deposits, conversion);
  - cross-tenant 404s;
  - CSP and no inline code;
  - no cost data where a role may not see it.

## 6. Delivery in three steps (recommended)

F4 is the largest phase so far, so each part is reviewable on its own (CLAUDE.md §17):

- **F4a – Catalogue and suppliers:** products (with units and conversion), categories, suppliers. Report, acceptance, commit.
- **F4b – Stock and purchasing:** inventory (stock, movements, adjustments) and purchases (create, confirm, cancel, pay). Report, acceptance, commit.
- **F4c – Money:** cash sessions (with close and deposits/withdrawals), expenses, customers and debts. Report, acceptance, commit.

## 7. Tests and review

- **Feature tests:** for every page, as in §5.
- **Browser (Playwright) on the throwaway `umucyo_f1_browser_test`, seeded through the API.** Each check compares the screen with the API, and the money and stock with the ledgers.
  - **F4a:** create and edit a product with a crate unit; conversion change kept in the history; deactivate; suppliers.
  - **F4b:**
    - an adjustment raises stock and writes a movement;
    - a decrease below zero is refused;
    - purchase draft → confirm (stock and average cost) → pay (cash session) → cancel (stock back);
    - a double click creates one record.
  - **F4c:**
    - deposit and withdrawal (manager only);
    - close with a counted amount (difference shown, session closed);
    - cash expense (in the session);
    - customer debt from a credit sale → payment → balance and statement.
- **Matrix and keyboard:** axe and overflow at 8 widths × 2 themes per page; keyboard walkthroughs of the forms and dialogs.
- **Suites:** the full Laravel and legacy suites, build sizes, and the F0–F3 browser regression.

## 8. Out of scope

- Reports and exports (F5).
- Areas, tables, users, audit and the organization (F6).
- Offline (F7): expenses stay online until F7, although the backend sync supports them.
- Expense-category management (no API).
- Supplier payments outside a purchase (no API).
- Stock counts or stock-take sessions, barcode label printing, imports.
- Any API, schema or ability change; new packages.

## 9. Decisions for you

1. Approve F4 as described, **delivered as F4a, F4b, F4c (recommended)**, or as one phase.
2. Unit conversion and price history **on the product page for managers (recommended)**, or later with the F6 settings.
3. Expense categories: **use the existing categories read-only; adding categories needs a backend change for your approval (recommended)**.
4. Closing a cash session **shows counted, expected and the difference in a confirmation step before saving (recommended)**.
5. Payments without a `client_id` (F4-1): **build F4 with the lock-and-reload protection above, and record making these endpoints idempotent as a later backend item for your approval (recommended)**, or make that backend change first.
6. Still open: the API limit F2b-1 (busy back-office forms also count against it), the B9 parity date drift, deleting the throwaway databases.
