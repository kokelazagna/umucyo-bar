# F5 – Reports, print and CSV/XLSX exports (built 2026-12-08, D-095, D-096, D-097)

Status: **built 2026-12-08, accepted by the owner 2026-12-08 (D-098). Not committed.**
Proposal `F5_REPORTS_PROPOSAL.md` (D-093), approved as recommended (D-094). Extended during the review on the owner's request (D-096, §2a):
"make this part of date on dashboard as the same on report … and add more different charts where necessary like on reports and dashboard".

**No schema, API, ability or business-rule change.** Every figure comes from `GET /api/v1/reports/{slug}`, and every file from `GET /api/v1/reports/{slug}/export`, as the accepted B9 API builds them. The pages compute no total. Pages are online only.

## 1. What was built

**Navigation:** Reports is now a real link for owner, manager and stock manager. A cashier still has no Reports item. Only the F6 administration items remain "Soon".

**Report library (`/reports`, `web.reports.index`):**
- the reports the role may open, grouped as the API groups them: Sales, Purchases and stock, Money;
- one row per report with its description and a "Period" or "Today" badge;
- a search over titles and descriptions, in the page.

Owner and manager see all 15 reports. A stock manager sees the 6 purchase and stock reports.

**Report page (`/reports/{slug}`, `web.reports.show`):**
- **Period** (range reports only):
  - quick periods Today, Yesterday, This week (from Monday), This month, Last month and This year, in Africa/Kigali time;
  - From and To dates;
  - the dates live in the URL;
  - the report's own default opens first, as the API decides, and the matching chip shows as pressed.
- **Snapshot reports** (stock balance, low stock, expired, supplier balance, customer debt) show "As of" today and have no period controls.
- **Summary:** the API's `summary` as figure cards, formatted by type. A negative profit also says "Loss" in words, not by colour alone.
- **Chart:** on four reports only (D-094):
  - weekly and monthly sales: revenue per week or month;
  - gross profit: profit per day;
  - daily sales: the API's "Collected in cash / by Mobile Money / by bank / by card" figures. Each row of that report is one sale, not one day, so a bar per row would mean nothing (see §3).

  Chart rules:
  - each bar is one value from the API;
  - all rows of the period are loaded in one request of up to 500 rows, again only when the period changes;
  - if a day shows a loss, no chart is drawn and a note says the table lists every day, because a scale that starts at zero cannot show a loss honestly.
- **Table:**
  - the API's columns in order, numbers right-aligned;
  - one line per row; wide reports scroll in their own container;
  - the API's totals row at the bottom;
  - "Totals and summary cover all N rows of the period";
  - rows per page (10/25/50/100, the shared list control) and paging.
- **Notes:** the API's notes under the table.
- **States:**
  - loading skeletons;
  - an error state with "Try again";
  - an empty period ("Nothing in this period"), which still shows the zero totals.
- **Downloads:**
  - Excel and CSV are fetched with the session, so a refusal shows as a "Download refused" message ("Too many rows for Excel; use CSV", no permission). A JSON error is never saved as a file.
  - The button is locked while the file is built.
  - The file keeps the server's name, for example `bssbms_daily_sales_2026-12-01_2026-12-08.csv`.
  - The server writes the `report_export` audit row.

**Print view (`/reports/{slug}/print`, `web.reports.print`):**
- `x-layouts.print` (always light, no shell), A4 landscape through a named `@page`;
- header: organization, title and print time; period, printed by, row count;
- the summary, every row of the period (fetched 500 at a time), totals and notes; the table header repeats on each sheet;
- above 5,000 rows (`PRINT_MAX`, D-094) nothing is printed, and the page suggests CSV or a shorter period;
- "Print" on the report page opens this view with `?print=1`, which prints once all rows are in;
- "Back to the report" keeps the period.

## 2a. Owner request during the review (D-096): one period bar and more charts

**Dashboard period bar:**
- It now has the reports' layout: one card with the quick-period chips on the left and From/To dates on the right, always visible. The period is written out below with a calendar icon.
- The chips are Today, Yesterday, This week, This month, **Last month** and **This year**. The last two, and any dates typed in, are sent as the existing D-085 custom range (`period=custom&from&to`), which allows at most 366 days and nothing after today. No API change.
- The "Choose dates" chip and its "Show" button are gone: changing a date applies it, as on the reports.
- The pressed chip follows the dates shown, so "This month" typed in by hand also presses "This month".
- Wrong dates show a message under the bar, and the server checks them again.

**New charts.** Each bar is one value the API sent; the page only orders the list and keeps the largest ten.

| Page | Chart | Values |
|---|---|---|
| Dashboard | Money in the period | sales, cash received, purchases and expenses from `figures` |
| Dashboard | Products per category | `categories` (replaces the plain list) |
| Product sales report | Top 10 products by revenue | row `revenue` |
| Stock balance report | Top 10 products by stock value (cost) | row `value` |
| Customer debt report | Customers who owe the most | row `debt` |
| Supplier balance report | Largest balances owed to suppliers | row `balance` |
| Daily expense report | Expenses by category | the API's per-category summary lines |

**Real charts (D-097).** After seeing the first version the owner asked for real charts instead of progress-like horizontal bars. Rankings and money in the period are now vertical bars with a value axis starting at zero (`renderBarChart`, at least 6 slots so one bar keeps a normal width). Shares of a whole (payment methods on the daily sales report, expenses by category, products per category on the dashboard) are a donut with a legend (`renderShares` → `renderDonut`) when there are at most 5 positive items, otherwise vertical bars of the largest 10. Names and values stay readable as text (legend, or a visually hidden table under each bar chart); colour never carries meaning alone. On acceptance (D-098) the dashboard's "Money in the period" got narrow columns, one colour each, and a legend with each name and value. The top-10 charts load all rows of the period once (up to 500); a note says so if there are more.

**Still without a chart:**
- net profit: the rows are lines of a statement;
- purchases;
- low stock;
- expired;
- damaged;
- cash reconciliation: differences can be negative.

**Shared code:**
- `lib/periods.js`: the quick periods and the pressed chip, used by both pages.
- `ub-period-bar` and `ub-period-label`: the period bar CSS (renamed from `ub-report-period*`).

## 2. Shared code

- `lib/bar-chart.js` (new): the dashboard's bar chart, moved out so the reports can use it. It adds two options: `maxLabels` (thins the axis labels on long series) and `minSlots` (keeps a short series at a normal bar width). `pages/dashboard.js` now calls it; its output is unchanged.
- `pages/reports.js` (new): library search, report page, downloads and print view.
- Web routes (`routes/web.php`):
  - the library lists the catalogue entries the role may open (static `ReportCatalog` metadata, no tenant data);
  - a report or print page needs the report's own ability: 403 page otherwise, 404 page for an unknown slug;
  - the API checks role, slug and ability again on every call (P-038).
- CSS: `ub-report-*` (library, period, figures, toolbar, totals, notes, print).

## 3. Differences from the proposal

| Proposal | Built | Why |
|---|---|---|
| Rows per page 25/50/100/500 | 10/25/50/100, the shared list control | Same control as every other list; the print view loads all rows anyway |
| Daily sales chart: sales per row | Collected per payment method (the API's summary figures) | A daily sales row is one sale, so a bar per row would mean nothing; each bar is still one API value |
| — | Chart hidden when a day shows a loss | A zero-based bar scale cannot draw a loss honestly; the table lists it |

## 4. Browser review (built-in browser and `tests/Browser/f5-reports.mjs`, throwaway database `umucyo_f1_browser_test`, port 8001)

Built-in browser as the owner at 1440 px:
- the library, in two columns without gaps;
- daily sales: 115 sales today, revenue 142,500 RWF. The totals row equals the summary (paid 125,500 + credit 17,000);
- the payment-method chart, and the note "18 cancelled";
- weekly sales, with one week drawn at a normal bar width;
- gross profit (This month pressed by default) and its chart;
- stock balance (as of today, 13 products) and net profit (no totals row; the API sends none);
- "This month" wrote `?from=2026-12-01&to=2026-12-08` to the URL and to the print link;
- the print view held all 115 rows with the same totals;
- the Excel refusal message (answer simulated in the page; no file saved);
- direct export calls: xlsx and csv files with the server's names, and 422 for an unknown format.

`tests/Browser/f5-reports.mjs` (final run, after every fix):
- **all 15 reports:** summary, totals, column headers, rows and row count equal the API;
- library search;
- the "Last month" preset (URL, pressed chip, print link);
- the print view holds every row of the period;
- xlsx and csv files carry the server's names;
- the two top-10 charts equal the largest API values;
- the dashboard "Last month" fills the dates and URL and draws the money chart;
- roles: a stock manager sees 6 reports and gets a 403 page on a money report; a cashier has no Reports item and gets a 403 page;
- **matrix:** library, dashboard, product sales, daily sales, stock balance, net profit and the weekly print view, at 320–1920 px in both themes. Every cell has no page overflow, no serious or critical axe violation and no console error.

Fixed during the review:
- the library's two columns left a gap (now CSS columns);
- one week drew a full-width bar (`minSlots`);
- text cells wrapped into tall rows (one line per row);
- at 320 px, the "Totals cover …" line overflowed, and so did the money figures (two per row on phones, values wrap);
- the dashboard dates stacked (fixed field width).
- One script check was a timing race, now fixed: it read the pressed chip before the answer arrived.

## 5. Tests

| Run | Result |
|---|---|
| `tests/Feature/Frontend/F5ReportsPagesTest.php` (new) | **8 passed**. It covers: the role matrix on all 15 reports and both print views; guest redirect; unknown slug → 404 page; the library per role (15 / 6); controls per report kind; which reports have which chart; navigation `aria-current`; nonce CSP, no inline code or `style=`; no amount in the markup |
| `tests/Feature/Frontend` (after the D-096 and D-097 changes) | **94 passed** (1,337 assertions). `F1ShellAuthTest` now counts Reports as built; `F3DashboardTest` checks the new period bar and the money chart |
| Full Laravel suite (before the D-096 dashboard changes) | **334 passed, 7 skipped**, 0 failed. Not re-run after D-096; the later changes touch only the dashboard and report views and scripts, re-tested by the Frontend folder and the three browser scripts |
| `tests/Browser/f5-reports.mjs` (new; re-run after D-097, top charts read from the hidden table) | checks **74/74**, matrix **112/112** |
| `tests/Browser/f3-dashboard.mjs` (category chart selector updated; zero-axis check scoped to the 7-day chart after D-097) | flows and keyboard **53/53** (new check: money chart legend and colours match the API, D-098), matrix **48/48** (re-run after D-098) |
| `tests/Browser/f1-flows.mjs` ("Soon" count now 4) | flows and keyboard **35/35**, matrix **80/80** (re-run after D-097) |
| `pint --dirty`, `npm run build` | clean, passes |
| Legacy suites | **not run**: no legacy file changed |

## 6. Open points

- The API limit of 60 requests a minute (F2b-1) still applies. A print of 5,000 rows uses 10 requests, and a chart report one more per period change.
- New reports, filters (per category, per cashier) or comparison with an earlier period need backend changes and your approval.
- Reports are online only (offline is F7).
