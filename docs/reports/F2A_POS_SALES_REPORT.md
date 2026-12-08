# F2a – Point of sale and sales history: build report

**Date:** 2026-12-08 · **Branch:** `phase-4-b1-laravel-foundation` · **Status:** built (D-069),
**accepted by the owner (D-070)**. Nothing committed.
**Approved scope:** `F2_POS_TABLES_SALES_PROPOSAL.md` (D-067), approved as recommended (D-068),
part **F2a**. Tables and tabs follow in F2b.

## 1. What was built

| Area | Result |
|---|---|
| POS `/pos` (`pos.sell`) | Catalogue from `GET pos/products` (pages of 100), category chips with counts, local search on name, code or brand, an exact barcode or code match (or a single result) added with Enter. Tiles show the price per first unit, stock, "N left" for low stock and "Out of stock" (disabled). Products with more than one unit open a unit picker that shows what is available per unit |
| Current order | Lines with − / quantity / +, remove, clear. A warning when a line asks for more than is in stock (the server decides). Totals are a **preview** computed in whole francs and labelled as such; the saved receipt shows what the server recorded |
| Customer | **Owner rule (D-071): a customer is recorded only for someone who owes money.** A fully paid sale is walk-in and asks for no customer. When the payments leave an unpaid amount, the section "Customer who owes the unpaid amount" appears with a search of registered active customers (`customers?status=active`, roles with `customers.view`), showing their debt and credit limit. There is no "Name only" option, so the POS never creates a customer. Clear also forgets the chosen customer. Roles without `customers.view` are told to take the full amount |
| Discount | Manager only (`sales.discount`); the field is not rendered for cashiers, and the API checks it again |
| Payments | Cash, Mobile Money, card, bank (the API's methods; nothing invented). The first row follows the total; "Split payment" adds rows prefilled with the remainder; references for non-cash methods. The balance line says paid in full, change/over, or the amount on credit. The manager-only "Allow over the credit limit" box appears only when debt + credit exceeds the limit |
| Checkout | `POST sales` with a `client_id` kept across retries of the same order and renewed on any change. Charge is enabled only with lines, online, an open cash session and no request running. A 409 duplicate with `sale_id` shows the already-saved sale. 422 errors go to their line, discount, customer or name field plus the form alert. The success dialog shows the server's receipt number, total, paid and credit, with **Print receipt** and **New sale** |
| Cash session | Status badge in the POS bar. Without an open session an alert explains why and offers **Open cash session** (`POST cash/sessions`, opening amount prefilled with the suggested float). Closing stays in F4 (D-068) |
| Offline | Online only until F7 (D-068): an "Offline" badge and alert, Charge disabled, the order kept; back online re-enables Charge |
| Sales `/sales` (`sales.view`) | Filters (receipt search, status, from, to) kept in the URL, 25 per page, Previous/Next, loading, empty, error with retry. "New sale" for users who can sell |
| Sale `/sales/{id}` | Lines, payments, summary (subtotal, discount, total, paid, on credit), details (status, date, seller, customer), cancellation notice. No cost or profit figures. **Cancel sale** (danger) only when `Gate::allows('cancel')` and the sale is completed: dialog with a required reason (3–255 characters), `POST sales/{id}/cancel`, then reload |
| Receipt `/sales/{id}/receipt` | Print layout (80 mm column, also A4), always light even with a dark preference (`fixedTheme`), organization name, receipt meta, lines, totals, payments, "CANCELLED" mark. `?print=1` opens the print dialog |
| Navigation and home | POS and Sales are now live links (current page marked through `match`); Tables stays "Soon" (F2b). The home modules list shows "Ready" with a link for built modules |

Pages are named `web.pos`, `web.sales.index`, `web.sales.show`, `web.sales.receipt`, because the
`/api/v1` route names are unprefixed (`sales.index` already belonged to the API). A test guards
against collisions. The sale pages look the sale up through the tenant-scoped model, so another
organization's sale is a 404.

**No API route, controller rule, schema, migration or business rule changed.** All amounts
saved, stock deducted and cash recorded come from the accepted B7/B6 actions.

## 2. Files

New:
- Views: `pos/index`, `sales/{index,show,receipt}`.
- JavaScript: `resources/js/pages/{pos,sales}.js`, `resources/js/lib/{format,dom}.js`.
- Tests: `tests/Feature/Frontend/F2aPosSalesTest.php`, `tests/Browser/f2a-pos-sales.mjs`.
- Screenshots: `docs/reports/f2a-screens/`.

Changed:
- `routes/web.php` (4 pages) and `config/navigation.php` (POS and Sales routes, `match` key).
- `Shell.php` (current page via `match`) and `AppServiceProvider` (composer for `pos.*`, `sales.*`).
- Layouts:
  - `app`: `wide` prop and `head` slot;
  - `base`: `fixedTheme`;
  - `print`: always light, `head` slot, and a fix for the wrong `Format` namespace (an F0 bug).
- `home.blade.php`: "Ready" modules link to their page.
- JavaScript UI:
  - `ui/theme.js`: honours a fixed theme;
  - `ui/controls.js`: the search clear button fires `input`;
  - `ui/api-form.js`: new success mode `event`, which dispatches `ub:api-success`.
- `components.css`: POS, order, payment, unit picker, sales, totals and receipt sections. Also the print header wraps on phones.
- Icon sprite: adds `ban` (61 icons).
- `vite.config.js`: two page entries.
- Tests:
  - `F1ShellAuthTest` and `f1-flows.mjs`: the "Soon" count went from 15 to 13 for the owner;
  - `F2aPosSalesTest`: new.

Bundles (gzip): `pos.js` 5.45 KB and `sales.js` 2.05 KB, loaded only on their pages. Shared CSS is 10.72 KB.

## 3. Tests (real results, 2026-12-08)

| Suite | Result |
|---|---|
| `tests/Feature/Frontend/F2aPosSalesTest.php` | **8 passed** (frontend folder 48 passed after the D-071 change). Covered: the customer section starts hidden and has no name-only option; pages per role (stock manager 403, guest redirected); manager-only controls and no cost fields; navigation links and current page; own sale 200 / other organization 404; receipt always light; cashier sees no cancel; cancelled sale offers no cancel; web and API route names never collide; nonce CSP, no inline code |
| Full Laravel suite | **282 passed, 7 skipped, 1 failed**. The failure is `ReportsDashboardParityTest`, the **pre-existing B9 parity date drift**: the reference says `T-7`, today computes `T-8` (F0 report §6.1). F2a does not cause it |
| Pint | passed |
| Browser `f2a-pos-sales.mjs` on `umucyo_f1_browser_test` (seeded through `/api/v1`) | **60/60** flow and keyboard checks after the D-071 change (56/56 before); **64/64** matrix (`/pos`, `/sales`, a sale, its receipt × 8 widths × 2 themes: axe WCAG 2.2 AA with no serious/critical findings, no horizontal overflow, no console/CSP errors, receipt always light) |
| F1 / F0 regression (`f1-flows`, `f0-review`, `f0-keyboard`) | 35/35 + 80/80; 32/32; 27/27 |
| Legacy (PHP 8.2, `umucyo_live1011_test`) | Lint and path checks OK; cross-tenant 42/0; reference 92/0; login 15/0; acceptance 31/0; render OK. The uncommitted fingerprint file was saved and restored (byte-identical) |

Browser flows (real API, real database rows checked through the API):

- **Cashier: catalogue and search.** Catalogue and chips, search, and the barcode → unit picker.
- **Cashier: cash sale.** 2,400 RWF; stock goes down by 2 base units.
- **Cashier: lost answer.** The server saved the sale but the page saw a network failure; retrying the same order returns the saved sale. Exactly one sale exists.
- **Cashier: double click on Charge.** One sale.
- **Cashier: payment variants.** Split cash + Mobile Money with a reference. A fully paid sale shows no customer section; paying 500 of 1,500 shows it, and the 1,000 goes on the chosen customer's account.
- **Cashier: refused cases.** An unpaid amount with no customer chosen, a customer with a limit of 0, and more than in stock. All are refused with the server's message and nothing is saved. Clear also forgets the customer.
- **Cashier: offline.** Charge is disabled and the order is kept.
- **Cashier: no session.** Session closed through the API → alert → open from the POS → sell.
- **Manager: discount.** 200 → total 1,000.
- **Manager: sales list.** Newest first; receipt search kept in the URL.
- **Manager: detail and cancel.** A short reason is refused, then cancel with a valid reason. Stock is restored; the cancelled mark shows.
- **Manager: receipt.** Stays light with a dark preference.
- **Stock manager.** 403 on the POS.

Keyboard:
- Search, Enter adds the single match, Tab to the tiles (visible focus), Enter on a tile.
- Space on + keeps focus; the unit picker takes focus.
- Tab from the payment reaches Charge; Enter saves; the dialog has focus; Escape returns to search.

Not run: the real printer output (only the print layout and `window.print()` trigger were checked).

## 3a. Change after acceptance (D-071)

The owner set the rule that customers are recorded only for sales that are not fully paid. The POS was changed in the frontend only (`pos/index.blade.php`, `pages/pos.js`). The server rule is unchanged: `CreateSale` already requires a customer only when there is credit. The API's `customer_other` field (legacy name-only customer) still exists, but the POS no longer sends it. Re-run after the change: frontend feature tests 48 passed; browser 60/60 and 64/64. The full Laravel suite and the legacy suites were not re-run, because no PHP outside the POS view changed.

## 4. Visual review

Fixes made during the review (screenshots and the built-in browser):

- Tile names had an `aria-label` that did not contain the visible text (axe `label-content-name-mismatch`); the visible text is now the name.
- On desktop the order panel could push **Charge** below the window. The panel is now bounded to the window and scrolls, with the pay area pinned at its bottom: at 1280×800, Charge sits at y 703–759.
- Tiles were widened to 152 px minimum so "1,500 RWF / bottle" no longer touches the edge.
- At 320 px the receipt header was wider than the screen (numbers do not wrap). It now wraps and uses a smaller title on phones.

Screenshots at 375 / 768 / 1440 px in both themes: `docs/reports/f2a-screens/`.

## 5. Quality gates

| # | Gate | Result |
|---|---|---|
| 1 | Professional SaaS look | pass – screenshots |
| 2 | Visual hierarchy | pass – total and Charge dominate the order panel |
| 3 | Design-system consistency | pass – tokens only (`DesignTokensTest`), `x-ui` components, templates mirror `x-ui.product-tile` / `order-line` |
| 4 | Desktop, tablet, mobile | pass – 64/64 matrix; tablet keeps the pay area sticky |
| 5 | States | pass – loading skeletons, empty, no results, error + retry, no session, offline, refused (422/409), success dialog, cancelled, forbidden |
| 6 | Understandable workflow | pass |
| 7 | Permissions | pass – discount, override, customers and cancel follow the abilities; the API re-checks |
| 8 | Accessibility | pass – axe, keyboard walkthrough, live region for search results, labelled quantity inputs |
| 9 | Existing behaviour | pass – no API change; all suites green apart from the pre-existing drift |
| 10 | Performance | pass – catalogue searched locally, page bundles 5.45 / 2.05 KB gzip |
| 11 | Offline | as approved – online only until F7, order kept, Charge disabled offline |
| 12 | Real browser review | pass – §4 |

## 6. Testing links

- `http://localhost:8001/pos` – the throwaway `umucyo_f1_browser_test` with the seeded test products, customers and an open cash session. Accounts: `f1_cashier`, `f1_manager`, `f1_owner`, `f1_stock` (refused). The test password is in `platform/tests/Browser/f1-seed.php`.
- `http://localhost:8001/sales` – sales history; open a sale for detail, cancel and receipt.
- `http://localhost:8000/pos` – `umucyo_dev`; sign in with your own development account. Selling there writes real rows to the development copy.

## 7. Open items for the owner

1. ~~Accept F2a~~ accepted (D-070); commit on request. The fingerprint file and `SyncApiTest.php` stay out of the commit.
2. F2b (tables and tabs) next.
3. B9 parity date drift fix: it changes the parity reference, so it needs approval.
4. Deleting the throwaway databases needs approval; they are left in place.
