# F3 – Dashboard: proposal

**Date:** 2026-12-08 · **Branch:** `phase-4-b1-laravel-foundation` · **Status:** proposal (D-074),
waiting for approval. Nothing built.
**Roadmap:** `F0_F8_FRONTEND_ASSESSMENT.md` §8: F3 is "Dashboard". It builds on F0 (stat card,
bar chart, meter, the P-073 Stripe-like dashboard pattern), F1 (shell, home placeholder) and
F2 (POS, sales and tables, which the dashboard links to).

## 1. Goal

The home page `/` becomes the real dashboard. Each role sees the state of the business it is
responsible for, at a glance, with **only real figures from the accepted dashboard API**.
- **Manager and owner:** money for a chosen period, the last 7 days, recent sales, the cash session.
- **Cashier:** the cash session, open tabs, recent sales.
- **Stock manager:** stock value and low stock.

**No API, schema or business-rule change.** The figures are what `GET /api/v1/dashboard`
computes; the page only displays them.

## 2. Verified inputs (accepted API, checked 2026-12-08)

`GET /api/v1/dashboard?period=today|yesterday|this_week|this_month` (`dashboard.view`: owner,
manager, cashier, stock manager; `DashboardController`, `DashboardData`). The server leaves out
each block the role may not see (B9 V5). The page never computes figures.

| Block | Field | Who gets it (server) | Meaning |
|---|---|---|---|
| Period | `period {key, from, to}` | everyone | Dates on the database clock; a week starts on Monday; an unknown key gives 422 |
| Money figures | `figures {sales, sales_n, gross, net, expenses, purchases, cash, debts}` | `reports.sales_money` (manager, owner) | Completed sales and their count; gross profit = sales − cost of the active lines; net = gross − expenses; purchases that are not cancelled; cash received = cash sale payments + cash debt payments; **`debts` is the current total customer balance, not a period figure** |
| Today | `today` | manager, owner | The same figures for today (legacy) |
| 7-day chart | `chart[7] {label, date, value, pct}` | manager, owner | Completed sales per day, **always the last 7 days**, whatever the period |
| Recent sales | `recent_sales[6]` | `sales.view` (manager, cashier, owner) | Receipt, date, total, credit, status, customer |
| Stock | `stock {products, units, value?}` | everyone; `value` (at cost) only with `reports.stock` (manager, stock manager, owner) | |
| Low stock | `low_stock {count, items[6]}` | everyone | Name, quantity, minimum, base unit |
| Categories | `categories[6]` | everyone | Products per category |
| Cash session | `cash_session {id, opened_at} \| null` | everyone | The open session, if any |

Also available without a new endpoint: `GET /api/v1/tables` (`tables.serve`: manager, cashier,
owner), which gives the open tabs and their amount due (the F2b floor uses it).

**Not available, so not shown:**
- comparisons with an earlier period (no "12% more than last week");
- payment methods split;
- a custom date range on the dashboard;
- sales per staff member;
- hourly sales.

Those belong to the reports (F5), or would need a backend change.

## 3. Page

| Route | View | Ability | Replaces |
|---|---|---|---|
| `/` (`home`, unchanged name) | `dashboard/index` | `dashboard.view` (every role) | The F1 home placeholder |

**What is removed from the F1 home:**
- The "Your workspace" module table: the sidebar already shows every module, with "Soon" for the unbuilt ones.
- The account card: the user menu and the profile page already show the account.

The greeting stays in the page header. The page script is `resources/js/pages/dashboard.js`; the data comes from one API call (P-070).

## 4. Screen design (P-073: Stripe-like "the period first, the figures, one honest chart, then the detail")

**Manager and owner**
1. **Header:**
   - greeting and organization;
   - actions: **New sale** (POS) and **Tables**, by ability;
   - refresh;
   - "Updated 14:32".
2. **Period chips:** Today, Yesterday, This week, This month. The choice is kept in the URL (`?period=`), so a reload or a shared link keeps it. The dates are written out, for example "Mon 1 – Tue 8 Dec 2026".
3. **Four main figures** (`x-ui.stat-card`): **Sales** (and "N sales"), **Gross profit**, **Expenses**, **Net profit**. A negative net profit is shown with a minus sign and the words "Loss", never by colour alone.
4. **Secondary figures:**
   - **Cash received** in the period;
   - **Purchases** in the period;
   - **Customer debts**, labelled "owed now" so nobody reads it as a period figure.
5. **Two cards side by side:**
   - **Sales, last 7 days:** a bar chart drawn by the page script with the same honest scale and hidden table as `x-ui.chart-bar`. Its own caption says "last 7 days", because it does not follow the period.
   - **Cash session:** open since 08:12, with a link to the POS; or "No open session", with **Open cash session** (the F2a dialog). Closing stays in F4.
6. **Recent sales:** receipt (links to `/sales/{id}`), time, customer, total, and a status badge with text (Completed / Cancelled / On credit). "View all" links to `/sales`.
7. **Stock:**
   - **Low stock** (count, then the 6 items with quantity and minimum in base units). With none: "All products are above their minimum level."
   - **Stock value at cost**, products, units in stock.
   - Top categories.

**Cashier:** no money figures and no period chips, because the server sends none.
- Cash session card.
- **Open tabs** (count and amount due, linking to `/tables`; decision 2).
- Recent sales.
- Low stock, which tells the cashier what is running out at the bar.
- Products.
- Actions: New sale, Tables.

**Stock manager:** stock value, products and units, low stock, categories and the cash-session status. No money figures, no sales.

**States:**
- skeletons on first load;
- an error state with retry;
- an empty organization ("No sales yet", "No products yet" with what to do);
- zero figures shown as 0 with "No completed sales in this period", never hidden;
- offline: the last figures stay, marked "Offline – figures from 14:32", and refresh is paused;
- a refused or expired session handled by the shell (F1).

**Refresh (decision 4):**
- on load, on a period change and on "Refresh";
- when the browser tab becomes visible again;
- every 2 minutes while visible.

That is one request each time, far under the 60/min limit (F2b-1).

**Layout:**
- 1440 px and above: four figures in a row, then chart and cash side by side.
- 768–1024 px: two columns.
- 320–390 px: one column, figures in two columns where they fit, period chips scrolling in their own row.

Tokens and `x-ui` components only; both themes.

## 5. Security, money and tenancy

- Figures come only from the API answer, as strings formatted with the existing `format.js`. There is no arithmetic in the page, so no rounding differences.
- **Server-side blocks:**
  - The Blade view renders a block's frame only when the role may see it (`@can`). A cashier's page has no money markup at all, not just hidden markup.
  - The API leaves the data out anyway (B9 V5), so hiding is never the protection.
- The organization comes from the session: the same `auth` + `tenant` middleware as F1 and F2. A feature test checks that the money markup is absent for a cashier and a stock manager.
- No inline code; CSP as F0–F2.

## 6. Tests and review

- **Feature tests:**
  - the page renders for each role;
  - money sections and period chips only for manager and owner;
  - stock value only for manager, stock manager and owner;
  - recent sales and open tabs only where allowed;
  - guest redirected;
  - no workspace table;
  - CSP and no inline code;
  - the F1 tests that read the old home are updated.
- **Browser (Playwright) on the throwaway `umucyo_f1_browser_test`**, reusing the F2a and F2b seeds (real sales, a credit sale, a cancelled sale, an open tab, low stock):
  - **every figure on screen equals the API answer** for each period;
  - period chips (URL kept on reload);
  - chart values in the hidden table;
  - cash card opens a session;
  - recent sale link;
  - open-tabs tile matches the floor;
  - per-role blocks for owner, manager, cashier and stock manager;
  - offline keeps figures and pauses refresh.
- **Matrix and keyboard:** axe and overflow at 8 widths × 2 themes for each role's dashboard; a keyboard walkthrough (period chips, refresh, links).
- **Suites:** the full Laravel and legacy suites, and build sizes.

## 7. Out of scope

- Reports, exports and print (F5).
- Period comparisons, payment-method split, custom dates, staff and hourly figures (reports, or a backend change).
- Closing a cash session (F4).
- Inventory pages for the low-stock links (F4): the items are listed without a link until then.
- Offline dashboard data (F7).
- Any API, schema or ability change; new packages.

## 8. Decisions for you

1. Approve F3 as described: the dashboard replaces the F1 home at `/`, and the workspace table and account card are removed **(recommended)**.
2. Open tabs on the dashboard for cashiers and managers, from the existing `GET tables` (one more request, no backend change) **(recommended)**, or dashboard API only.
3. No comparisons with an earlier period, since the API has none and figures are never invented **(recommended)**. Adding them later is a backend change for your approval.
4. Refresh on load, period change, button, tab return and every 2 minutes while visible **(recommended)**, or manual only.
5. Still open: the API limit (F2b-1), the B9 parity date drift, deleting the throwaway databases.
