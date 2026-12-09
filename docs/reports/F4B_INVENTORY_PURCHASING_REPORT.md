# F4b – Inventory and purchases (built 2026-12-08, D-083)

Status: **accepted by the owner on 2026-12-08 (D-089). Committed with F4a in `d6afd89` (D-087), pushed (D-092).**
Scope approved in D-079 (F4 delivered as F4a, F4b, F4c). Requested again on 2026-12-08:
"purchases and inventory are still showing 'soon' update it". Row actions added at the same time:
"on product list add column of actions where there is view, edit and delete … professional icons …
apply this to other tables where needed".

No schema or business-rule change. One approved API addition (D-084, §2b) and one additive API change made on the owner's explicit request (D-085, §2c, flagged for acceptance). Every figure and every change goes through the accepted
B5/B6 API (`/api/v1`). Online only (offline comes with F7).

## 1. What was built

| Screen | Route (name) | Ability | Content |
|---|---|---|---|
| Stock | `/inventory` (`web.inventory.index`) | `stock.manage` | Products with stock in the base unit, minimum, selling units, average cost; search, status, low stock, rows per page; "New adjustment" and a per-row adjust; per-row "view movements" |
| Movements | `/inventory/movements` | `stock.manage` | Every stock movement with the balance after it; filters product, type, dates; references link to the purchase or sale |
| Adjustments | `/inventory/adjustments` | `stock.manage` | Manual adjustments with type, change, value and user; filters type and dates |
| Adjust dialog | on the three pages | `stock.manage` | Product, unit, type (damaged, expired, missing decrease; returned increases; correction asks for the direction), quantity, reason; a preview of the stock before and after, marked "refused" if it would go below zero; the server decides |
| Purchases | `/purchases` (`web.purchases.index`) | `purchases.manage` | Reference, date, supplier, total, paid, balance, status; filters reference (live), supplier, status, dates |
| New purchase | `/purchases/new` | `purchases.manage` | Supplier (or "Other / new supplier"), date, notes, lines (product, unit, quantity, unit cost suggested from the purchase price × unit factor until edited), preview total, amount paid now and payment method; saved as a draft |
| Purchase page | `/purchases/{id}` | `purchases.manage` | Status, totals (total, paid, still owed), items, details (who recorded, confirmed, cancelled and when); **Confirm** (draft → stock in), **Record payment** (defaults to the balance), **Cancel** (reason 3–255; stock reversed by the server), **Print** |

Navigation: Inventory and Purchases are links now (no "Soon"); the inventory sections are a tab-style
sub-navigation (`inventory/partials/subnav`, `aria-current="page"`).

F4-1 (D-079) is kept: purchase creation, confirm, pay, cancel and stock adjustments take no
`client_id`, so the page locks while saving and, if the answer is lost (network or 5xx), reloads and
says to check before trying again. It never retries by itself.

## 2. Row actions (all lists)

| List | Actions |
|---|---|
| Products | View (quick-view drawer with every field), Edit (product page), Deactivate / Activate |
| Categories | View products (products filtered by the category), Edit (dialog), Deactivate / Activate |
| Suppliers | View, Edit (supplier page, details form focused), Deactivate / Activate |
| A supplier's purchases | View (purchase page) |
| Purchases | View |
| Sales history | View, Receipt |
| Stock | View movements, Adjust |

- Icons from the existing sprite: eye, pencil, ban / circle-check, printer, arrow-up-down.
- The buttons are quiet. Their tooltip and accessible name include the record, e.g. "Edit Primus 72cl".
- **Delete is shown as deactivate.** Records are never deleted (CLAUDE.md §9). A single-row
  deactivate uses the same confirmation as the bulk action: "… stays in the history but can no
  longer be chosen. Nothing is deleted."
- Products table width:
  - Category, Purchase price and Selling units show from 1600 px (all of them are in the quick view).
  - Barcode shows from 1280 px; between 480 and 1279 px it moves under the name.
  - Measured with no overflow at 1024 (718/718), 1280 (958/958), 1440 (1118/1118) and 1920 px.
  - On phones the table scrolls inside its card; the page itself does not overflow (375 px: document 375).

## 2a. Cash payments and the invoice (owner requests, 2026-12-08)

- **Cash payments** ("fix this when record payment"; "if it that of the session, must give clear error"):
  - The server rule is unchanged. Cash paid to a supplier comes out of the open cash session, and is
    refused without a session or beyond the cash expected in the drawer.
  - The payment dialog and the new-purchase form now show under the payment method what the open
    session holds, before saving. For a role that cannot see the session (stock manager), they say
    when cash is refused.
  - When the drawer cannot cover the balance, the payment dialog starts on Mobile Money. This is a
    default that can be changed, not a rule.
  - A refusal is shown as a clear alert, for example: "Cash payment refused by the cash session: the
    drawer holds 18,300 RWF, less than 28,800 RWF. Pay with Mobile Money, Bank or Card, pay a smaller
    part in cash, or add cash to the session (deposit) first." There is also a message for "no cash
    session is open".
- **Purchase invoice** ("make sure when print invoice, is a professional invoice"):
  - New page `/purchases/{id}/invoice` (`web.purchases.invoice`, `purchases.manage`), printed on A4.
  - Logo and organization; supplier and buyer.
  - Invoice number, dates, status and payment state (Unpaid, Partly paid, Paid in full).
  - Numbered lines with quantity, unit cost and amount.
  - Subtotal, total, amount paid and a highlighted balance due; notes; signature lines.
  - A "Cancelled" stamp on a cancelled purchase.
  - "Print invoice" on the purchase page and a printer action on the purchases list open it with
    `?print=1`.

## 2b. Quantity and buying price on the purchases list (D-084, API addition approved 2026-12-08)

- `GET /api/v1/purchases` now returns `items` on each row: product, unit, quantity, base quantity,
  unit cost (the buying price per purchased unit) and line total.
  - The lines are loaded in **one query for the whole page**, from the tenant-scoped purchase ids.
  - Read only: nothing is recalculated.
  - The OpenAPI description is updated.
- The list shows **Products**, **Quantity** (e.g. "2 crate") and **Buying price** (e.g. "9,600 RWF").
  There is one line per item, with at most 3 lines then "+n more"; the tooltip gives the price per unit.
- Date and supplier moved under the reference. Paid shows from 1600 px, Balance from 1280 px.
- The list fits without scrolling: 1024 (717/717), 1280 (973/973), 1440 (1133/1133) and 1920 px (1437/1437).
- New tests:
  - `InventoryPurchasingApiTest::test_the_purchase_list_carries_each_purchase_lines`: the lines, and
    one query on `purchase_items` per page.
  - `InventoryPurchasingTenancyTest::test_the_purchase_list_lines_never_include_organization_b`.

## 3. Fixes found during the review

- The movements, products and purchases lists lost a select filter given in the URL (for example
  `?product=1` from "view movements"): the first load ran before the options arrived. Each list now
  waits for its options before the first load.
- `.ub-subnav` current tab styled like the selected tab.

## 4. Data recorded for the review (throwaway browser-test database only, port 8001)

Through the UI and the same API the page uses, in the test organization "Akagera Lounge (test)":

| Reference | State |
|---|---|
| PUR-20261208-0001 | confirmed, 1,000 paid (Mobile Money), then cancelled ("Browser review of F4b"), stock reversed |
| PUR-20261208-0002 | 2 crates Primus + 24 Fanta, confirmed, fully paid (Mobile Money) |
| PUR-20261208-0003 | new supplier "Kigali Soft Drinks Ltd", Skol and Mutzig, confirmed, 10,000 paid by bank, balance owed |
| PUR-20261208-0004 | 3 crates Primus, draft (waiting for the delivery) |

Plus one adjustment: Primus 72cl, damaged, 2 bottles (60 → 58). A 100-bottle decrease was refused
by the server, with the error under Quantity.

No data was written to `umucyo_dev` or to the live database.

## 5. Browser review (built-in browser, 2026-12-08)

All checks passed:

- **Inventory:**
  - the stock list;
  - the adjust preview, plus a refused decrease and a saved adjustment;
  - movements filtered by product from the row action;
  - sub-navigation.
- **Purchases:** a new purchase with the suggested cost and the preview total; save draft, confirm,
  record payment, cancel, each with its toast.
- **Purchases list** with its row actions.
- **Products:** the quick view, and a single-row deactivate with its confirmation and toast.
- **Widths** in §2.

Screenshots: 390 / 768 / 1024 / 1440 px in both themes, per screen and dialog:
`docs/reports/f4b-screens/`.

## 6. Tests

See §6.1 for the results (real runs only).

- New `tests/Feature/Frontend/F4bInventoryPurchasesTest.php`:
  - who may open the pages: owner, manager and stock manager 200, cashier 403; guests are sent to sign-in;
  - another organization's purchase is a 404 page;
  - navigation and the current sub-page;
  - live filters, rows per page and an Actions column with view on every list, and no delete anywhere;
  - the purchase page dialogs;
  - nonce CSP and no inline code.
- Updated: `F1ShellAuthTest` and `tests/Browser/f1-flows.mjs`. Inventory and Purchases are built, so
  there are 8 "Soon" items instead of 10.

### 6.1 Results

- `php artisan test tests/Feature/Frontend`: **76 passed** (945 assertions), 2026-12-08, after the
  row actions, cash note and invoice. This includes F4b (7 tests) and the updated F1 and F4a tests.
- After D-084, `php artisan test tests/Feature/Purchasing tests/Feature/Frontend`: **92 passed**
  (1276 assertions). `tests/Feature/Api` (OpenAPI coverage) passed in the same session.
- After D-085/D-086, full Laravel suite `php artisan test`: **318 passed, 7 skipped, 1 failed**
  (27972 assertions). The failure is `ReportsDashboardParityTest`: the legacy fingerprint stores dates
  relative to the day it was recorded ("T-7" on 2026-12-07); on 2026-12-08 the same fixed date is
  "T-8". The test depends on the date, so the failure is not caused by this change. The fingerprint
  file (already modified in the working tree) was left untouched, as instructed.
- Not run yet for this round:
  - the full Laravel suite;
  - the legacy suites;
  - the browser regression scripts F1–F4a. They are due before acceptance.

## 2c. Owner review fixes (D-086) and dashboard dates (D-085), 2026-12-08

Request: "when i print small part is not visible like status, date … when record payment status does not
change to paid … on sale, i see customer when no credit … this page is not designed well: /tables … on
dashboard, show also range of dates or specific date", plus "anything else i do not mention".

- **Invoice print:** the header grid is now `1fr 1fr max-content` and the meta values never wrap, so
  status, dates and payment fit on A4 (checked at 690 px, the A4 content width: no clipping).
- **Payment state:** a purchase keeps its lifecycle status (Draft, Confirmed, Cancelled). A second badge
  shows Unpaid, Partly paid or Paid, derived from paid vs total, on the list and the purchase page.
  Recording a payment updates it at once. Nothing is stored; no rule changed.
- **Customer only on credit (D-071):** sales list (Customer column replaced by On credit, with the
  debtor under the amount), sale detail ("Customer (on credit)", hidden otherwise), receipt and the
  dashboard's recent sales.
- **Table floor redesign (`/tables`):** a figures strip (open tabs, due on tabs, rounds to serve, free
  tables), a legend, area cards, and tiles that show their state with a colour dot and words, seats,
  and an "Open a tab" / "View tab" action; out-of-service tables are muted with no action. A Counter
  sale button links to the POS. No overflow at 375 px.
- **Dashboard dates (D-085):** a "Choose dates" chip opens From/To fields (To empty = one day). The
  API takes `period=custom&from&to` and uses the same `figures` formulas; it refuses invalid dates,
  reversed ranges, future ends and more than one year (422). The range is kept in the URL.
- Seen while reviewing: one test sale on the throwaway database has credit and no customer. It was
  left by the F2b browser script, whose cleanup removes its test customer. It is test data, not an app
  fault (the settle action requires a customer for credit).

Tests added: `CardCatalogDashboardTest` (3: one day and range, refusals, other organization),
`F3DashboardTest`, `F2aPosSalesTest`, `F2bTablesTest` (1 each), a payment-state assertion in
`F4bInventoryPurchasesTest`. OpenAPI: `period=custom`, `from`, `to`.

## 7. Open points

- F4c (cash sessions, expenses, customers and debts) is next.
- No browser script for F4b yet. The flows above were run by hand in the browser pane.
