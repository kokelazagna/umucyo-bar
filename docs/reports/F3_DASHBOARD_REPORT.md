# F3 – Dashboard: build report

**Date:** 2026-12-08 · **Branch:** `phase-4-b1-laravel-foundation` · **Status:** built (D-076),
**accepted by the owner (D-077)**. Not committed.
**Approved scope:** `F3_DASHBOARD_PROPOSAL.md` (D-074), approved as recommended (D-075).

## 1. What was built

| Area | Result |
|---|---|
| Home `/` (route name `home` unchanged, now also `can:dashboard.view`) | The F1 placeholder (workspace table, account card) is replaced by the dashboard. The header greets the person and names the organization and role. Its actions depend on the role: **New sale** (`pos.sell`), **Tables** (`tables.serve`), and **Refresh** for everyone |
| Manager and owner | **Period chips:** Today, Yesterday, This week, This month. The choice is kept in the URL as `?period=`, and the dates are written out. **Four figures:** Sales (with the number of completed sales), Gross profit, Expenses, Net profit. A loss shows a minus sign, the word "Loss" and red text, so colour is never the only signal. **Secondary figures:** Cash received, Purchases, Customer debts ("owed now, not a period figure"). **Sales, last 7 days:** a bar chart whose caption says it does not follow the period |
| Every role | **Cash session:** open since when, or "No cash session is open". Roles with `cash.operate` get an **Open cash session** button, which opens the POS dialog with the suggested opening amount. **Low stock:** the count badge and 6 items with quantity and minimum in base units; out-of-stock items in red with the quantity "0". **Stock:** products and units in stock, plus the stock value at cost for `reports.stock` roles. **Products per category** |
| Cashier and manager | **Open tabs:** the count and amount due, from `GET tables` (the same display sum as the F2b floor), with a link to the floor. **Recent sales:** receipt (links to the sale), time, customer, total, and a status in words (Completed, Cancelled, On credit, Open tab), plus "View all" |
| Stock manager | Stock value, low stock, categories and the cash-session status only |
| States | Skeletons on first load. A load error shows an error state with "Try again", never empty figures. A failed refresh keeps the figures and shows a toast. Zero figures stay visible with "No completed sales in this period". Empty lists have their own text. Offline: the figures stay, with "The figures below are from 14:32", and Refresh is disabled. An expired session is handled by the shell (F1) |
| Refresh (D-075) | On load, on a period change, on Refresh, when the browser tab becomes visible again, and every 2 minutes while visible. That is one dashboard request (plus `tables` for cashiers and managers) each time |

**Per role, server side:** every block is rendered only when the role may see it (`@can`), so a cashier's page contains no money markup at all. `GET /api/v1/dashboard` leaves the same data out (B9 V5). Both are tested.

**No API route, controller rule, schema, migration, ability or business rule changed.** Every figure is shown as the API answers it. The only sum in the page is the open-tab total, a display of server amounts, exactly like the F2b floor summary.

## 2. Files

New:
- `resources/views/dashboard/index.blade.php`
- `resources/js/pages/dashboard.js` (8.6 KB, 3.6 KB gzip)
- `resources/views/pos/partials/cash-session-dialog.blade.php`: the open-session dialog, split out of `cash-session.blade.php` so the dashboard uses the dialog without the POS alert. The POS and the tab include it as before.
- `tests/Feature/Frontend/F3DashboardTest.php`
- `tests/Browser/f3-dashboard.mjs`
- `docs/reports/f3-screens/`

Changed:
- `routes/web.php`: `/` → `dashboard.index`, with `can:dashboard.view`.
- `AppServiceProvider`: the shell composer covers `dashboard.*` instead of `home`.
- `resources/js/lib/format.js`: `compact()` for the chart axis, the same as `Format::compact`.
- `components.css`: the `ub-dash*` section (figure grid 1 / 2 / 4 columns, secondary figures, short lists, a full-width row for roles without the chart).
- `vite.config.js`: the page entry.
- `pos/partials/cash-session.blade.php`: now includes the dialog partial.

Removed: `resources/views/home.blade.php`, the F1 placeholder, replaced as approved.

## 3. Tests (real results, 2026-12-08)

| Suite | Result |
|---|---|
| `tests/Feature/Frontend/F3DashboardTest.php` | **5 passed**. Covered: the blocks per role (owner, manager, cashier, stock manager: money, stock value, recent sales, open tabs, open session, New sale); the placeholder is gone; guests are redirected; the API still sends a cashier no money; nonce CSP and no inline code |
| Frontend folder (F0–F3) | **59 passed** (566 assertions), after the final changes |
| Full Laravel suite | **293 passed, 7 skipped, 1 failed**; the failure is the pre-existing B9 parity date drift (`ReportsDashboardParityTest`), not caused by F3 |
| Pint | passed (fixed formatting in the new test file) |
| Browser `f3-dashboard.mjs` (throwaway `umucyo_f1_browser_test`) | **52/52** flow and keyboard checks; **48/48** matrix (owner, cashier and stock manager × 8 widths × 2 themes: axe WCAG 2.2 AA with no serious/critical findings, no horizontal overflow, no console/CSP errors), on the final code |
| Browser regression, on the final code | F1 35/35 + 80/80; F2a 60/60 + 64/64; F2b 49/49 + 32/32 (run without screenshot folders, so their committed screenshots are unchanged) |
| Legacy (PHP 8.2, `umucyo_live1011_test`) | Lint and path checks OK; cross-tenant 42/0; reference 92/0; login 15/0; acceptance 31/0; render OK. The fingerprint file was saved and restored (byte-identical) |

Browser flows (real API):

- **Owner**
  - The dashboard replaces the placeholder, and Home is current in the navigation.
  - **Every figure on screen equals the API answer** for Today, This week, This month and Yesterday: the four figures, the three secondary figures, the count note and the chip state.
  - The period is kept in the URL and survives a reload; Today removes it.
  - Chart: 7 bars equal the API values, the scale starts at 0, and an accessible table has 7 rows.
  - Recent sales match the API (count and first receipt), each with a status in words, and the link opens the sale.
  - Low stock, stock and categories match the API; open tabs equal the floor.
  - Refresh reloads. A failed load shows the error state, and "Try again" recovers.
  - Offline keeps the figures with their time and disables Refresh; back online clears the message.
  - No console errors.
- **Cashier**
  - With the cash session closed, the card says so in words.
  - **Open cash session** suggests the last closing amount and opens the session, which the server confirms.
  - No money figures, chips, chart or stock value; recent sales and open tabs are shown.
  - The API sends no money either.
- **Manager:** figures equal the API; stock value and open tabs are shown.
- **Stock manager:** stock blocks and the value equal the API; no money, sales, tabs, New sale or open-session button.
- **Keyboard:** period chips have a visible focus ring, Tab moves between chips, Enter selects "This week", and "View all" can be reached by Tab.

## 4. Visual review

Fixed during the review:

- The script used its constants before they were defined (it did not load at all). The start of the script moved to the end of the file.
- Four figure cards wrapped as 3 + 1 at medium widths. Now 1 column on phones, 2 × 2 from 480 px and 4 in a row from 1280 px.
- Sales on open tabs showed the raw status "open"; now "Open tab", as in the sales history.
- On phones the recent-sales table scrolled and hid the total and status. The time and customer columns now give way below 480 px.
- The time column was right-aligned under a left-aligned header.
- For the cashier and the stock manager, the cash-session and open-tabs cards sat in a narrow column beside empty space. Without the chart they now share the full row.

**Note on the test data:** the throwaway database's products were stocked through adjustments without a purchase cost. "Gross profit" therefore equals "Sales", and "Stock value at cost" is 0 RWF there. These are the server's real answers for that data, not a display error. Real data with purchase costs shows real profit.

Screenshots: owner at 375 / 768 / 1440 px in both themes, cashier and stock manager at 1440 px in both themes, and the keyboard check: `docs/reports/f3-screens/`.

## 5. Quality gates

| # | Gate | Result |
|---|---|---|
| 1 | Professional SaaS look | pass – screenshots |
| 2 | Visual hierarchy | pass – period, four figures, then chart and cash, then detail (P-073) |
| 3 | Design-system consistency | pass – tokens, the stat-card, chart and card markup |
| 4 | Desktop, tablet, mobile | pass – 48/48 matrix |
| 5 | States | pass – §1 |
| 6 | Understandable | pass – every figure has a plain note; debts are marked "owed now" |
| 7 | Permissions | pass – blocks per role in the page and the API, tested |
| 8 | Accessibility | pass – axe, keyboard, chart table, statuses in words |
| 9 | Existing behaviour | pass – no API change; suites in §3 |
| 10 | Performance | pass – 1–2 requests per refresh, 3.6 KB gzip |
| 11 | Offline | as approved – figures kept and marked, refresh paused (data offline is F7) |
| 12 | Real browser review | pass – §4 |

## 6. Open items for the owner

1. Accept F3, then commit on request (the fingerprint file and `SyncApiTest.php` stay out).
2. Still open: API limit F2b-1 (60 a minute per user), the B9 parity date drift, deleting the throwaway databases.
3. Possible later additions, each a backend change needing approval: comparisons with an earlier period, the payment-method split on the dashboard, custom dates. Reports (F5) will cover the detail.

## 7. Testing links

- `http://localhost:8001/` – the throwaway database.
  - Accounts: `f1_owner` and `f1_manager` (money figures), `f1_cashier` (cash session, tabs, sales), `f1_stock` (stock).
  - The test password is in `platform/tests/Browser/f1-seed.php`.
- `http://localhost:8000/` – `umucyo_dev`, with your own development account.
