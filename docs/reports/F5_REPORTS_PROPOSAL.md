# F5 – Reports, print and CSV/XLSX exports: proposal

**Date:** 2026-12-08 · **Branch:** `phase-4-b1-laravel-foundation` · **Status:** proposal (D-093),
**approved as recommended (D-094)**.

**Roadmap:** `F0_F8_FRONTEND_ASSESSMENT.md` §8 defines F5 as "Reports, print, CSV/XLSX exports". It builds on:
- F0: tables, filters, the print layout and the dashboard chart pattern;
- F1: shell and navigation;
- F3: period picker;
- F4: list helpers and the scrolling print table.

## 1. Goal

The last "Soon" item in the Insights group, **Reports**, becomes a live page. It shows the 15 reports of the accepted B9 API, each with:
- a period;
- summary figures;
- a paged table with totals;
- notes;
- print (or save as PDF);
- Excel (.xlsx) and CSV downloads.

**No API, schema, ability or business-rule change.** Every figure comes from `GET /api/v1/reports/{slug}`, and every file from `GET /api/v1/reports/{slug}/export`, exactly as the server builds it. The page computes no total of its own.

## 2. Verified inputs (accepted B9 API, checked 2026-12-08)

| Endpoint | Answer | Notes |
|---|---|---|
| `GET reports` | `data: [{group, reports: [{slug, title, kind, desc}]}]` | Only the reports the role may open. Groups: Sales, Purchases and stock, Money |
| `GET reports/{slug}?from&to&page&per_page` | `{slug, kind, from, to, period, title, columns[{key,label,type}], rows, totals, summary[[label, value, type]], notes[], meta{total_rows, page, per_page}}` | Totals and summary cover **all** rows of the period, not only the page. `per_page` is at most 500. The period is never an error: a missing date takes the report's default and a reversed range is swapped |
| `GET reports/{slug}/export?format=xlsx\|csv&from&to` | A file download | Writes a `report_export` audit row. 422 if the format is wrong, or "Too many rows for Excel; use CSV" |

**Column types** in the builders: `money` (42), `int` (10), `date` (4), `pct` (2), and text. One formatter per type is enough for every report.

**Kinds:**
- `range` (10 reports): a from/to period.
- `snapshot` (5 reports: stock balance, low stock, expired, supplier balance, customer debt): "as of today", no period.

**Who sees what** (`Abilities.php`):

| Ability | Roles | Reports |
|---|---|---|
| `reports.sales_money` | manager and owner | 4 sales reports, 5 money reports |
| `reports.stock` | stock manager, manager and owner | 6 purchase and stock reports |

A cashier sees no reports, so the sidebar item is hidden for that role, as today.

## 3. Pages (`routes/web.php`, `auth` + `tenant`; names `web.reports.*`)

| Path | Route | Access | Content |
|---|---|---|---|
| `/reports` | `web.reports.index` | either report ability | Report library, grouped as the API returns it |
| `/reports/{slug}` | `web.reports.show` | the report's own ability | One report |

The web route checks the slug against `ReportCatalog`. An unknown slug, or a report the role may not open, gives the same 404 or 403 page as other modules, so no data is ever shown. The API checks again on every call.

## 4. Screen design (P-073: Stripe-like figures and tables)

**Library (`/reports`):**
- one card per group with a row per report: icon, title, one-line description and a "Today" or "Period" hint;
- a search field filters the titles in the page.

**Report page (`/reports/{slug}`):**
- **Header:**
  - the title and the period label from the API ("2026-12-01 to 2026-12-08", "as of 2026-12-08");
  - actions: Print, Excel, CSV.
- **Period bar** (range reports only):
  - the presets Today, Yesterday, This week, This month, Last month, This year, and Custom (from/to);
  - the dates live in the URL, so a report can be bookmarked and shared inside the organization.
  - The report's own default opens first, as the API decides.
- **Summary figures:** the API's `summary` as figure cards, formatted by type (money in RWF, count, percent). Net and gross profit show positive and negative as text, not colour only.
- **Table:**
  - the API's columns in order;
  - money, count and percent right-aligned with tabular figures, dates in the local format;
  - the totals row from the API, pinned at the bottom of the page of rows;
  - rows per page 25/50/100/500 and paging;
  - wide reports scroll in their own container, as the F4 statement does.
- **Notes:** the API's notes in a quiet block under the table.
- **States:** loading, error with retry, and an empty period ("No sales in this period"). A report with zero rows still shows its zero totals.

**Downloads:**
- The file is fetched with the session (`fetch` → blob → save), so a refusal (422 "Too many rows for Excel; use CSV", or 403) shows as a clear message. A JSON error is never saved as a file.
- The button is locked while the file is built.
- The server writes the audit row; the page adds nothing.

**Print:**
- a print view (`?print=1` in `x-layouts.print`, always light, A4 landscape);
- organization name, title, period, generated time and the person who printed it, then summary, table and totals;
- all rows of the period are printed, fetched page by page up to the 500-row page limit, with a stop and a message beyond 5,000 rows suggesting CSV instead.

**Charts (recommended: a small, honest chart on four reports only):**
- the daily, weekly and monthly sales reports get a bar chart of sales per row (day, week or month);
- gross profit gets the same for profit;
- no chart elsewhere: tables say more for stock and balances.
- The chart is drawn from the rows already loaded for the page, using the F3 dashboard chart (plain SVG, no library). No new number is computed: each bar is one API value.

## 5. Security, money and tenancy

- The organization comes only from the session (the API takes it from `TenantContext`); no organization id is ever in a URL or request.
- The web pages check the abilities only to choose what to render. The API re-checks the role, the slug and the report's ability before any query (P-038).
- Exports keep the server's audit row (`report_export`), including the period and format.
- No figure is computed in the browser. Totals and summaries are shown as the server sends them.
- Pages carry the nonce CSP with no inline code, like F0–F4.
- **Rate limit (F2b-1, still open):** the API limit is 60 requests a minute per user. Printing a long report fetches up to 10 pages; that is within the limit, but it is noted as a risk.

## 6. Delivery

One phase. F5 is much smaller than F4: two pages over three endpoints. It ends with a report, your acceptance and a commit.

## 7. Tests and review

- **Feature tests:**
  - role matrix: owner and manager see all 15; a stock manager sees only the 6 stock reports and gets 403 on the others; a cashier and a guest get no access;
  - unknown slug → 404;
  - library markup follows the role;
  - navigation `aria-current`;
  - nonce CSP, no inline code or `style=`.
- **Browser (Playwright) on the throwaway `umucyo_f1_browser_test`:**
  - each of the 15 reports opens;
  - the summary and totals on screen equal the API answer;
  - the period presets change the dates in the URL;
  - Excel and CSV downloads arrive with the expected file names;
  - the Excel refusal message shows when there are too many rows;
  - print preview shows all rows.
- **Matrix:** axe and overflow at the 8 widths × 2 themes for the library and three representative reports (daily sales, stock balance, net profit). Keyboard walk through the period bar and downloads.
- **Suites:** the full Laravel suite and the F1 browser script. B9 parity is unaffected, because no backend code changes.

## 8. Out of scope

- New reports, new figures or new filters the API does not have, such as per-category or per-cashier filters, or comparison with the previous period. These need a backend change and your approval.
- Scheduled or e-mailed reports.
- The SUPER_ADMIN platform pages and the per-organization export (F6).
- Offline reports (F7). Reports stay online only.

## 9. Decisions for you

1. Approve F5 as described, as **one phase (recommended)**.
2. Charts: **a small bar chart on the three sales reports and gross profit only (recommended)**, charts on more reports, or no charts.
3. Print: **all rows of the period up to 5,000, beyond that suggest CSV (recommended)**, or print only the page on screen.
4. Downloads: **fetched with the session so errors show as messages (recommended)**, or plain links (simpler, but an error opens a JSON page).
5. Period presets: **Today, Yesterday, This week, This month, Last month, This year, Custom (recommended)**, or from/to fields only, as in the legacy page.
