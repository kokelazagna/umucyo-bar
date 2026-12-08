# F2 – POS, tables and tabs, sales: proposal

**Date:** 2026-12-08 · **Branch:** `phase-4-b1-laravel-foundation` · **Status:** proposal (D-067),
waiting for approval. Nothing built.
**Roadmap:** `F0_F8_FRONTEND_ASSESSMENT.md` §8 – F2 is "POS (tablet first) and tables and tabs,
receipts, sales history and cancel". It builds on F0 (components, P-073 POS and table-floor
patterns) and F1 (shell, `api-form.js`, session handling).

## 1. Goal

The first business screens of the new frontend: a fast, touch-first point of sale, the table
floor with tabs and rounds, and the sales history with receipts and cancellation. Each screen
uses only the accepted `/api/v1` endpoints (B7, B8, B13). **No API, schema or business-rule
change.** The server stays the only place where prices, totals, stock, credit and cash are decided.

## 2. Verified inputs (accepted API)

| Need | Endpoint | Ability | Facts checked 2026-12-08 |
|---|---|---|---|
| Catalogue | `GET pos/products?q=&category=&page=&per_page=` | `pos.sell` | Active products with units, selling prices, stock, `low_stock`; no costs (B13 G9) |
| Categories (filter chips) | from the catalogue rows (`category {id, name}`) | `pos.sell` | `GET categories` needs `catalog.manage`, which a cashier lacks, so the POS does **not** use it |
| Customers (credit sale) | `GET customers` | `customers.manage` | B4; "other" walk-in name via `customer_id=__other__` |
| Checkout | `POST sales` | `pos.sell` | `client_id` (8–64 chars, idempotent: a retry returns 409 "already saved", never a second sale), `items[] {product_id, unit_id, quantity}`, `payments[] {method, amount, reference}`, `discount`, `customer_id`, `override_limit`. Methods **cash, mobile_money, bank, card** (`CreateSale::METHODS`). Refusals are 422 with a field key (`cash_session`, `items.N.quantity`, `discount`, `payments`, `customer_id`, `override_limit`) |
| Cash session | `GET cash/sessions/current`, `POST cash/sessions {opening_balance}` | `cash.operate` | **Every sale needs an open cash session** (`CreateSale::NO_SESSION`) |
| Sales history | `GET sales?q=&status=&…`, `GET sales/{id}` | `sales.view` | detail = sale + items + payments; cost only with `sales.view_cost` (P-030) |
| Cancel | `POST sales/{id}/cancel {reason}` | `sales.cancel` (manager) | reverses stock and cash in the backend (B7) |
| Floor | `GET areas`, `GET tables` | signed in | B8 |
| Tabs | `GET/POST table-sessions`, `GET table-sessions/{id}`, draft items add/update/remove/clear, `serve`, `settle` (`client_id`, payments, discount, customer), `close` | `tables.serve` | drafts never touch stock; serve deducts once; settle idempotent (P-033) |
| Manager tab actions | `void {sale_item_id, reason}`, `transfer {target_table_id, reason}`, `merge {source_session_id, reason}` | `tables.manage` | B8 |

## 3. Pages (`routes/web.php`, `auth` + `tenant` + the page's ability)

| Route | Page | Who |
|---|---|---|
| `/pos` | Point of sale | manager, cashier, owner |
| `/tables` | Table floor by area (free / open tab / amount due) | manager, cashier, owner |
| `/tables/tabs/{id}` | One tab: draft round, served rounds, serve, settle, close; manager void/transfer/merge | same |
| `/sales` | Sales history (search, status, dates, paging) | manager, cashier, owner |
| `/sales/{id}` | Sale detail and receipt; print layout; cancel (manager) | same |

A page whose ability the role lacks renders the F1 403 page; the API checks again on every call.
The navigation items "Point of sale", "Tables and tabs" and "Sales" switch from "Soon" to links.

## 4. Screen design (P-073 Square/Toast references, F0 components)

**POS (tablet first, 16 px+ type, 56 px touch targets):**
- Catalogue loading: when the POS opens it reads the active catalogue in pages of 100 (the API
  maximum; the legacy POS also loads up to 1,000 products) and keeps it in memory, so search and
  category filtering are instant on cached data (CLAUDE.md §13). "Refresh" reloads it; prices
  and stock are always re-checked by the server at checkout.
- Left: search (name, code, brand, exact barcode; Enter on a barcode adds it),
  category chips, product tiles (name, price per unit, stock, low-stock badge; out of stock
  disabled). A product with several units (bottle / pack / crate) opens a unit picker.
- Right (bottom sheet below 1024 px): the current order – lines with − / + and remove,
  customer (walk-in, a customer, or a typed name), discount (shown only with `sales.discount`),
  payments (split, the four methods, reference for non-cash), credit-limit override (only with
  `sales.discount`, the manager ability the server checks).
- Totals in the cart are a **preview** labelled as such; the saved receipt shows the server's
  figures. Prices come from the catalogue; nothing is computed that the server does not
  recompute.
- Checkout: one `client_id` per attempt (kept across retries of the same cart, so a timeout
  then retry can never create two sales); the button locks while saving; success shows the
  receipt with print and "New sale". A 409 "already saved" shows that sale's receipt.
- Cash session: a status chip in the POS header. With no open session, the POS explains it and
  offers **Open cash session** (opening float) – see decision 2.
- Errors from the server land next to the line, discount, payment or customer they concern.

**Tables:** floor grouped by area (table tiles: free, open with amount and time); open a tab;
tab page with the product picker shared with POS, the draft round (edit, remove, clear),
**Serve round**, served rounds, **Settle** (same payment panel as POS, `client_id`), **Close**
(empty tab). Manager actions in a menu with a required reason and a confirmation dialog.

**Sales:** filterable table (receipt no., time, seller, customer, total, payment methods,
status); detail page with lines, payments, credit, cancellation info; print receipt
(`x-layouts.print`, always light, 80 mm friendly); **Cancel sale** (manager) with a reason in a
destructive confirmation dialog.

All states designed: loading skeletons, empty catalogue, no results, out of stock, no cash
session, validation errors, forbidden, network failure (see decision 3), saving, success,
duplicate, expired session (F1 dialog, the cart is kept in memory).

## 5. Security, money and tenancy

- No figure is computed for saving: the API receives only ids, quantities, payments, discount
  and customer, exactly as today, and returns the saved totals.
- Abilities shown/hidden from `Gate` for the session membership (display only); every action
  is re-checked by the API.
- Organization only from the session (F1); ids in URLs are looked up through tenant-scoped
  API calls, so another organization's sale or tab answers 404.
- Idempotency keys come from `crypto.randomUUID()`; never reused for a different cart.

## 6. Delivery in two steps (recommended)

F2 is the largest frontend phase. To keep each change reviewable (CLAUDE.md §17):

- **F2a – POS and sales:** `/pos`, cash-session open from POS, `/sales`, `/sales/{id}`, receipt,
  print, cancel. Report, your acceptance, commit.
- **F2b – Tables and tabs:** `/tables`, `/tables/tabs/{id}`, manager actions. Report, your
  acceptance, commit.

## 7. Tests and review

- **Feature tests:** pages render per role (403 for stock manager), navigation links now live,
  no costs in the POS page, cross-tenant ids → 404 page, CSP and no inline handlers.
- **Browser (Playwright) on the throwaway database** `umucyo_f1_browser_test` (reused, renamed
  in the docs as the frontend browser-test DB): the seed script adds products, units, stock,
  customers, areas and tables **through the real backend actions** (stock adjustment, so the
  ledgers stay consistent) and opens a cash session.
  Flows: sell cash; split payment; card with reference; credit sale within the limit; over the
  limit refused for a cashier; discount refused for a cashier; out of stock refused; **double
  click and retry create one sale** (DB count); no cash session → open → sell; cancel as
  manager restores stock (API check); receipt print layout; tab open → round → serve → settle
  → table free; void/transfer/merge as manager.
- axe + overflow at 8 widths × 2 themes for POS, tables, tab, sales, receipt; keyboard
  walkthrough (search, add, quantity, pay, complete without a mouse); a POS tablet review at
  768 and 1024 px in the built-in browser.
- Full Laravel and legacy suites; build sizes.

## 8. Out of scope

Offline POS and the sync queue (F7), cash closing and reconciliation (F4), floor setup – areas
and tables (F6), dashboard (F3), any API or schema change, new packages, receipt printers or
cash-drawer hardware.

## 9. Decisions for you

1. Approve F2 as described, **delivered as F2a then F2b (recommended)**, or as one phase.
2. Cash session in POS: **status plus "Open cash session" in POS; closing stays in F4
   (recommended)** – or status only (open in F4), which leaves the POS unusable until F4.
3. Offline in F2: **online only; when the connection drops, checkout is disabled with a clear
   message and the cart is kept; the offline queue comes in F7 (recommended, roadmap order)**.
   Until the cutover the legacy POS stays the offline fallback.
4. Floor setup (areas and tables): **F6 with administration (recommended)**; F2b uses existing
   tables. Alternative: a small setup page in F2b.
5. Browser test data: **reuse the throwaway `umucyo_f1_browser_test`, seeded through the real
   backend actions (recommended)**.
6. Still open from earlier: the B9 parity date drift; deleting the throwaway databases.
