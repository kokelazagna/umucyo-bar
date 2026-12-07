# B9 Reports and dashboard – legacy inspection and design report (revision 2)

**Date:** 2026-12-07. **Branch:** `phase-4-b1-laravel-foundation` @ `171bb9a`, the same as
`origin`. **Status:** revised proposal, **waiting for the owner's final approval** (§13).
**No B9 code is written.**

**Revision 2** answers the owner's review of revision 1. Revision 1 was approved in
principle, with six points to clarify:
1. **F1:** the voided-line correction in both apps, with the legacy part kept as a
   separate, explicitly approved task with regression tests (§8).
2. **F3:** a detailed time-zone compatibility and deployment recommendation, with no
   change to the production MariaDB configuration during B9 (§7).
3. **Cash reconciliation:** reuse the B6 `CashLedger` calculation and do not duplicate
   the cash direction logic (§5).
4. **Performance:** large datasets, deterministic sorting, pagination and full-data
   exports, without changing totals or summaries (§6).
5. **Fingerprints:** the B9 fingerprint file name, and the existing legacy fingerprint
   file preserved (§10).
6. **Authorization:** export authorization, tenant-scoped auditing and role checks before
   any report data is generated (§4).

This file replaces the revision-1 file `B9_REPORTS_DESIGN_PROPOSAL.md` (renamed, never
committed). The file named in the review, `B9_SALES_DESIGN_REPORT.md`, never existed.

Labels: **[V]** verified by running the real legacy code or a read-only query;
**[R]** read in the code, not run; **[P]** proposal.

---

## 0. State check [V]

- B0–B8 are committed and pushed: B8 is `d3393b6` + `2791393`, and the docs commit is
  `171bb9a` (D-033).
- **Working tree:**
  - this report;
  - its status lines in `DECISIONS.md` (D-034) and `PROJECT_STATUS.md`;
  - `tests/reference/legacy_report_fingerprint.json`, which differs only in line endings
    and stays out of commits.
- The six protected files are unchanged.
- **Real `bar_management_db`:**
  - only read-only counts, column listings and index listings ran on it;
  - it has 0 sales, 0 purchases and 0 voided lines.
- **Probes:** they ran on `umucyo_live1011_test` and were read-only (reports for B8
  parity organization 84, row counts, `EXPLAIN`).
- **Nothing else changed:** no MariaDB configuration, no schema, no data.

## 1. Legacy reports and dashboard: what they really do

### 1.1 Files and routes [R]

| File | Role |
|---|---|
| `app/Controllers/report_controller.php` (133 lines) | `report/index` (catalog by role), `report/show?r=slug&from&to[&export=xlsx\|csv][&page]` |
| `app/Services/report_service.php` (501 lines) | Catalog, `run_report()`, the 15 builders, `report_to_matrix()` for exports |
| `app/Models/report_model.php` (181 lines) | The queries, all `WHERE … organization_id = ?` |
| `app/Helpers/xlsx_helper.php` (153 lines) | A pure-PHP XLSX writer with its own zip builder; no extension needed |
| `app/Controllers/dashboard_controller.php`, `app/Services/dashboard_service.php`, `app/Models/dashboard_model.php` | The dashboard: tiles, 7-day chart, recent sales, low stock, categories, open cash session |
| `app/Views/reports/{index,show}.php`, `app/Views/dashboard/index.php` | Server-rendered pages (not ported in B9; frontend comes later, D-019) |

### 1.2 The shared report shape [R]

Every report returns the same array, so one page, one print layout and one exporter
serve all 15:

`{title, columns[{key, label, type}], rows[], totals|null, summary[[label, value, type]], notes[]}`

- **Column types:** `text`, `date`, `int`, `money`, `pct`.
- **Net profit:** some rows carry `_bold`.
- **Paging:** the page shows 12 rows at a time (`PER_PAGE`). Totals, summary and exports
  always use **all** rows.

### 1.3 The 15 reports [R]

| Slug | Kind (default period) | Roles besides the owner | Source and rule | Legacy order |
|---|---|---|---|---|
| `daily_sales` | range (today) | manager | Completed sales in the period, with payments by method; notes how many were cancelled | `s.id` |
| `weekly_sales` | range (last 55 days) | manager | Completed sales grouped by Monday-start week | `period` |
| `monthly_sales` | range (year to date) | manager | Completed sales grouped by `YYYY-MM` | `period` |
| `product_sales` | range (month to date) | manager | `sale_items` of completed sales: base quantity, revenue (before the sale discount), cost, profit, margin | `revenue DESC` |
| `purchases` | range (month) | manager, stock_manager | Purchases that are not cancelled (pending ones included), by `purchase_date` | `purchase_date, id` |
| `stock_balance` | snapshot | manager, stock_manager | Every product: quantity × average cost, quantity × selling price | `name` |
| `low_stock` | snapshot | manager, stock_manager | Active products with quantity ≤ minimum | `shortfall DESC, name` |
| `expired` | snapshot | manager, stock_manager | Expired, or expiring within 30 days (`CURDATE()`), with stock > 0 | `expiry_date` |
| `damaged` | range (month) | manager, stock_manager | Adjustments marked damaged, expired or missing, valued at the movement's `unit_cost` | `a.id` |
| `supplier_balance` | snapshot | manager, stock_manager | Suppliers with an outstanding balance > 0 (purchases that are not cancelled) | `balance DESC` |
| `customer_debt` | snapshot | manager | Customers with `current_debt` > 0, the oldest unpaid debt, an "OVER LIMIT" flag | `current_debt DESC` |
| `daily_expense` | range (today) | manager | Expenses by `expense_date`, a summary line per category | `expense_date, id`; categories by `c.id` |
| `gross_profit` | range (month) | manager | Per day: revenue (`sales.total_amount`) − cost (`sale_items.cost_total`) | day |
| `net_profit` | range (month) | manager | Gross profit − expenses by category. Stock write-off is shown as a note only. Owner withdrawals are excluded | fixed lines, categories by `c.id` |
| `cash_reconciliation` | range (today) | manager | Sessions opened in the period; expected = opening + in − out per transaction type; variance for closed sessions | `s.id` |

**Controller rules [R]**
- **Roles:**
  - the controller admits the manager and the stock manager (and the owner);
  - a cashier gets 403;
  - a report outside the user's role gets 403.
- **Unknown slug:** "Report not found." and a redirect.
- **Dates:**
  - an invalid date falls back to the default dates;
  - if `from` > `to`, the two are swapped;
  - snapshot reports show "as of today".
- **Export:**
  - the report is built first (`run_report`), **then** the audit row `report_export` is
    written (entity `report`, no id, details `"<slug> <period> (<format>)"`), then the
    file is sent;
  - the file is `bssbms_<slug>_<from>_<to>.xlsx|csv`;
  - the CSV starts with a UTF-8 BOM;
  - the matrix holds the title, a "generated by … on …" line, the summary, the header,
    the rows, the totals and the notes;
  - an `export` value other than `xlsx` or `csv` simply shows the page.

### 1.4 The dashboard [R]

| Block | Who sees it (legacy) | Source |
|---|---|---|
| Products registered, total stock units | manager, stock_manager | `get_stock_totals` |
| Stock value at cost | manager, stock_manager (computed for **every** role, hidden in the view for a cashier) | Σ quantity × average cost |
| Sales today (+ count), cash received today | computed only for a **manager** (`$isManager`) | `get_today_figures` (database `CURDATE()`) |
| Purchases, expenses, gross profit, net profit and customer debts today | manager | same |
| 7-day sales chart | manager | `get_sales_last_days(7)`: labels, values, bar % (minimum 3) |
| Recent sales (6) | manager, cashier | `get_recent_sales` |
| Low stock (6) and its count; products per category (6); open cash session | every role | `get_low_stock_products`, `get_category_product_counts`, `get_open_cash_session` |

**Figures**
- "Cash received today" = cash payments of **completed** sales, by `paid_at` today, plus
  cash debt payments today. This is a payments figure, not a drawer calculation.
- "Gross profit today" = sales today − Σ `cost_total`.
- "Net profit today" = gross profit − expenses today.

### 1.5 Findings [V] / [R]

| # | Finding | Evidence |
|---|---|---|
| **F1** | **Voided tab lines still count in product sales and in the profit figures.** A void marks the line `void` and returns the stock, but keeps its `subtotal` and `cost_total`. Three queries do not filter on `line_status`: `query_product_sales`, `query_cost_by_day` and the dashboard cost query. Product revenue and quantity are too high. The cost of goods sold includes goods that went back to stock, so gross and net profit are **too low** | **[V]** organization 84, 1 voided line of 1,000 at a cost of 833.33: product revenue **23,000** against 22,000 active; cost of goods **19,166.65** against 18,333.32; gross profit **2,133.35** instead of **2,966.68**. Real database: **0 voided lines** |
| **F2** | A tab bill is dated when its first round is served (`sales.sale_date`), not when it is settled. Its cash payments are dated on the settle day | **[R]** no `sale_date` update in `table_service.php` |
| **F3** | The legacy app never sets the database session time zone (details in §7) | **[V]** `@@time_zone = SYSTEM` (Africa/Johannesburg, +02:00) |
| F4 | Legacy money values are floats with noise (`2133.3499999999985`); display rounds them | **[V]** |
| F5 | The purchase report counts **pending** purchases in "Total cost" (balance 0 until confirmed) | **[R]**; test copy: 2 pending, balance 0.00 |
| F6 | The cash reconciliation recomputes "expected" from the seven transaction types. It equals the B6 `CashLedger` result because the seven types are exactly the `txn_type` enum, with the same signs | **[V]** |
| F7 | The dashboard computes the stock value at cost for every role and only hides it in the view | **[R]** |
| F8 | Reports load every row, then page in PHP. Only single-column indexes exist (§6) | **[V]** |
| **F9** | **Seven sort orders can tie.** `product_sales` (revenue), `stock_balance` (name), `low_stock` (shortfall, name), `expired` (expiry date), `supplier_balance` (balance), `customer_debt` (debt), and the dashboard low-stock list. Product names are **not** unique per organization (only code and barcode are). Within a tie, MariaDB may return any order, so pages can repeat or skip rows between two requests | **[V]** unique keys: `products (organization_id, product_code)` and `(organization_id, barcode)`; categories, customers and suppliers by code or name |

## 2. Laravel building blocks to reuse [V]

- **Abilities already in the matrix (B3):**
  - `reports.sales_money` (manager);
  - `reports.stock` (manager, stock_manager);
  - `dashboard.view` (manager, cashier, stock_manager);
  - `sales.view` (manager, cashier);
  - `sales.view_cost` (manager);
  - the owner passes all of them.
- **Shared services:**
  - `Money` (bcmath);
  - `TenantContext` (the organization from the session only);
  - `AuditLogger`;
  - **`CashLedger::summary()` with `IN`/`OUT`**, the only drawer calculation (§5).
- **Models** for every table involved, tenant-scoped (B2).
- **PHP 8.4** has `zip`, `bcmath` and `intl`. The legacy XLSX writer needs none of them.
- **Parity harness:** `tests/parity/legacy_action_runner.php`, the B4–B8 scenarios and
  snapshot helpers, and every B4–B8 write endpoint to build a scenario.

## 3. Proposed endpoints and files [P]

| Method and path | Ability | Legacy |
|---|---|---|
| `GET /api/v1/reports` (catalog filtered by role) | `reports.sales_money` or `reports.stock` | `report/index` |
| `GET /api/v1/reports/{slug}?from&to&page&per_page` | per report | `report/show` |
| `GET /api/v1/reports/{slug}/export?format=xlsx\|csv&from&to` | per report | `report/show&export=` |
| `GET /api/v1/dashboard` | `dashboard.view` | `dashboard/index` |

**Report response:** the legacy shape (`title`, `columns`, `rows` of the requested page,
`totals`, `summary`, `notes`), plus:
- `slug`, `kind`, `from`, `to`, `period`;
- `meta {total_rows, page, per_page}`.

**Dashboard response:** only the blocks the role may see (§1.4, V5).

**Planned files**
- `app/Reports/ReportCatalog.php`: the slugs, titles, groups, kinds, defaults and
  abilities.
- `app/Reports/ReportPeriod.php`: the default dates, the fallback and the swap.
- `app/Reports/Report.php`: the shared shape and the running totals.
- `app/Reports/Builders/*`: one class per report, with the legacy SQL, scoped by
  `TenantContext`.
- `app/Reports/Export/{ReportMatrix, CsvWriter, XlsxWriter}.php`: a port of
  `report_to_matrix` and `xlsx_helper`, streaming-capable (§6).
- `app/Support/Dashboard/DashboardData.php`.
- `app/Http/Controllers/{Reports/ReportController, DashboardController}.php`.
- `app/Http/Requests/Reports/ReportRequest.php`.
- **Modified:**
  - `app/Services/CashLedger.php`: add `summaries()` (§5);
  - `routes/api.php`.

**Not in B9:** report pages, charts and print layout (F-phases); new reports; any schema
change.

## 4. Authorization, roles and export auditing: the order of checks [P]

Every report and export request goes through these steps **in this order**. No report
query runs before step 4 passes.

| Step | Check | Failure | Data touched |
|---|---|---|---|
| 1 | Session, active user, active membership, active organization (B3 middleware) | 401 / 403 | none |
| 2 | Route ability: `reports.sales_money` **or** `reports.stock`. A cashier stops here, as in legacy | 403 | none |
| 3 | Slug known in `ReportCatalog` | 404 | none |
| 4 | The report's own ability (`reports.sales_money` or `reports.stock`) | 403 | none |
| 5 | Export only: `format` is `xlsx` or `csv` | 422 | none |
| 6 | Period: dates parsed with the legacy fallback and swap (never an error) | – | none |
| 7 | Export only: **the audit row is written** | – | `audit_logs` only |
| 8 | The report is built and returned or streamed | 500 on a database error | read-only |

**Audit row (step 7)**
- `report_export`, entity `report`, no id.
- The user id and the organization id come from `TenantContext`, never from the request.
  `AuditLogger` already takes the organization only from the context.
- The details text is the legacy one: `"<slug> <period> (<format>)"`.
- It is written **before** any report query, so that every export that starts is
  recorded. A refused request (steps 1–5) writes nothing.
- **Difference from legacy (V7):** legacy writes it after building the report. If a
  Laravel export fails during the build, the row still records the attempt.

**Dashboard:** `dashboard.view`, then each block only for the roles in §1.4. A block a
role may not see is **not computed**, not just hidden.

**Tests:**
- 4 roles × 15 reports × {show, export}.
- A refused request writes no audit row and runs no report query. This is checked with a
  query listener: zero `SELECT` statements on the report tables.
- Organization B's audit rows are never written for an export by organization A.

## 5. Cash reconciliation through the B6 `CashLedger` [P]

- **No new cash logic.**
  - The report's "expected" uses the B6 calculation: `CashLedger::IN`, `CashLedger::OUT`
    and the same `CashSummary` result as closing a session.
  - The report columns (cash sales, debt payments, deposits, suppliers, expenses,
    withdrawals, refunds) are read from `CashSummary::$byType`.
- **One addition to `CashLedger`:**
  - `summaries(iterable $sessions): array<int, CashSummary>` runs **one** grouped query
    (`cash_session_id, txn_type`) for all sessions in the report. This avoids one query
    per session.
  - It builds each result through the **same private method** that `summary()` will use.
  - `summary()` keeps its signature and results; only its internals move into that
    shared method.
  - The B6 tests (`MoneyApiTest`, `MoneyParityTest`) must stay green.
- **Variance:** counted − expected, rounded to 2 decimals with `Money`, only for closed
  sessions with a counted amount. This is the legacy rule; `CloseCashSession` uses the
  same formula.
- **Check:** for closed sessions, the parity test also asserts that the report's expected
  equals the stored `expected_closing` (F6).
- **Not affected:** the dashboard's "cash received today" is a payments figure (§1.4),
  not a drawer balance. It keeps its legacy query.

## 6. Performance, sorting, pagination and exports [P]

### 6.1 Volumes [V] / [A]

- **Today:**
  - real database: 0 sales;
  - test copy: 202 sales, 251 lines, 288 cash transactions;
  - every report query runs in milliseconds.
- **Assumption [A]** for one busy outlet: about 300 sales a day, which is about 110,000
  sales and 300,000 lines a year.
- **Report sizes:**
  - large reports are `daily_sales`, `purchases`, `damaged`, `daily_expense` and
    `cash_reconciliation`, whose rows grow with the period;
  - grouped and snapshot reports are bounded by the number of products, customers,
    suppliers, days, weeks or months (hundreds to a few thousand rows).

### 6.2 Query plans [V]

- **Sales queries** use `index_merge` on `idx_sales_organization` ∩ `idx_sales_status`,
  then filter on `sale_date`. A long-lived organization therefore reads **all** its
  completed sales for any period.
- **Cash and lines** use their foreign-key indexes.
- **Recommendation:** a composite index `sales (organization_id, status, sale_date)`
  (and similar on `stock_adjustments` and `cash_sessions`) would make each range a single
  index range.
  - This is a **schema change**, so it is **not in B9**. It goes into migration 004 or
    its own migration, with approval and a backup.
  - It changes no result.

### 6.3 Deterministic sorting (F9) [P]

- Laravel keeps every legacy sort key and appends the **primary key** as the last key:
  - `product_sales`: `revenue DESC, p.id`;
  - `stock_balance`: `name, p.id`;
  - `low_stock`: `shortfall DESC, name, p.id`;
  - `expired`: `expiry_date, p.id`;
  - `supplier_balance`: `balance DESC, s.id`;
  - `customer_debt`: `current_debt DESC, c.id`;
  - dashboard low stock: `…, id`.
- This changes no set of rows, total or summary. It only fixes the order inside a tie,
  so pages never repeat or skip rows.
- **Legacy:** no change is proposed (Q6). The parity test compares tied rows as an
  unordered group and every other row in order.

### 6.4 Pagination without touching totals [P]

- Totals and the summary are always computed over **all** rows of the period, never from
  a page, as in legacy.
- **One pass:** the builder reads the rows in report order and adds each row to the
  running totals with `Money`. It keeps only the rows of the requested page. This is the
  same arithmetic as legacy's `sum_report_rows`, without float error.
- **Memory:** one page of rows plus the totals.
- **Large id-ordered reports** (`daily_sales`, `damaged`, `cash_reconciliation`, and
  `purchases` / `daily_expense` by `(date, id)`) are read in key-set chunks of 1,000
  (`WHERE (key) > last`), not with `OFFSET`. Grouped and snapshot reports are read in one
  query.
- **Paging:** `per_page` defaults to 12 (legacy) and is capped at 500. A page past the
  end returns no rows, with the same totals and `meta`.
- **Summary sub-queries** (payments by method, cancelled count, expenses by category)
  stay separate aggregate queries, as in legacy.

### 6.5 Full-data exports [P]

- Exports always contain **every** row of the period, as in legacy, never a page.
- **CSV:** streamed (`StreamedResponse`): BOM, header lines, rows chunk by chunk, then
  totals and notes. The totals are written after the rows, as in the legacy matrix.
  **Memory is constant.**
- **XLSX:**
  - the sheet XML is written row by row to a temporary file;
  - the zip is then built from files, by the ported legacy writer adapted to stream, or by
    `ZipArchive` (in PHP 8.4);
  - the temporary file is deleted after sending;
  - **memory is bounded.**
- **Excel limit:** 1,048,576 rows per sheet. A report above it (not expected) answers 422
  "Too many rows for Excel; use CSV". The CSV has no limit.
- **Benchmark, during implementation:**
  - on `umucyo_laravel_test` only, a disposable benchmark organization with about 110,000
    sales and 300,000 lines;
  - **targets:** a one-year `daily_sales` page < 2 s, a full CSV < 30 s, PHP memory
    < 128 MB;
  - the results go in the B9 report;
  - if a target fails, the composite index (§6.2) is proposed for separate approval.
  - **No index or schema change is made in B9.**

## 7. Time zone: compatibility and deployment recommendation (F3) [V] / [P]

### 7.1 Facts [V]

| Layer | Legacy | Laravel |
|---|---|---|
| PHP clock | `date_default_timezone_set('Africa/Kigali')` (`app/config/app.php:74`) | `config/app.php` timezone `Africa/Kigali` |
| Database session clock | **Not set**: inherits the server (`@@global.time_zone = SYSTEM`, here Africa/Johannesburg) | `+02:00` on every connection (`config/database.php:88`, B1.1) |

**Columns in `bar_management_db`**
- **16 `DATETIME`** columns hold wall-clock time, written by database defaults or
  `NOW()` in the **session** zone:
  - `sales.sale_date`, `payments.paid_at`, `debt_payments.paid_at`;
  - `cash_sessions.opened_at/closed_at`;
  - `table_sessions.opened_at/closed_at`;
  - `orders.created_at`, `order_items.served_at`;
  - `purchases.confirmed_at/cancelled_at`, `sales.cancelled_at`;
  - `product_price_history.changed_at`, `users.last_login_at`;
  - `sync_log.client_created_at`, `schema_migrations.applied_at`.
- **28 `TIMESTAMP`** columns are stored in UTC and converted by the session zone on read
  and write (`audit_logs.created_at`, `stock_adjustments.created_at`,
  `cash_transactions.created_at`, …).
- **3 `DATE`** columns come from PHP or the user: `expenses.expense_date`,
  `purchases.purchase_date`, `products.expiry_date`.
- **36** columns default to `CURRENT_TIMESTAMP`. Legacy uses `NOW()`/`CURDATE()` in 22
  places, and `date()` 14 times.

**Kigali time** is UTC+2 all year, with no daylight saving. A fixed `+02:00` offset is
therefore exact, and needs no time-zone tables in MariaDB.

### 7.2 What happens where [V] / [R]

| Environment | Legacy session zone | Effect |
|---|---|---|
| This laptop (dev, copies) | SYSTEM = Africa/Johannesburg = UTC+2, no daylight saving | **Same as Kigali and as Laravel.** Every date in the reports and parity tests is consistent |
| A Linux server in UTC with no setting | UTC | Legacy writes `DATETIME` values **2 hours early**, while Laravel writes `+02:00`, so rows in the **shared** database disagree. A sale at 23:30 Kigali time is stored as 21:30, so daily reports split days at 02:00 Kigali time. "Today" (`CURDATE()`) is wrong from 00:00 to 02:00. `TIMESTAMP` columns read back in UTC in legacy and in +02:00 in Laravel |
| Moving the real database to the server | – | `mysqldump` writes `TIMESTAMP` values in UTC (default `--tz-utc`), so they stay correct. `DATETIME` values are copied as they are (Kigali wall time from this laptop); they stay correct **only if** the server session zone is `+02:00` |

### 7.3 Recommendation [P]

**Production**
- This is applied at deployment, **by the owner**, under the deployment approval. It is
  **not** applied in B9.
1. **Primary:** set the MariaDB server option `default_time_zone = '+02:00'` in the
   production server configuration (`[mysqld]`). It covers the legacy app with no code
   change and matches Laravel's session setting.
2. **Also:** set the server OS time zone to `Africa/Kigali`, so cron, logs and backup
   file names follow Kigali time.
3. **Keep:** Laravel `DB_TIMEZONE=+02:00` (already the default).
4. **Fallback,** only if the server setting cannot be controlled (managed hosting):
   - one `SET time_zone = '+02:00'` right after the legacy connection opens, in
     `app/config/connection.php` (not a protected file);
   - this is a legacy code change with its **own approval**.
5. **Verification after deployment:**
   - `SELECT @@global.time_zone, @@session.time_zone, NOW(), UTC_TIMESTAMP()` must show
     `+02:00` and NOW = UTC + 2;
   - legacy `date('c')` and Laravel `now()` show the same hour;
   - on a copy: one test sale through each app, with the same `sale_date` hour;
   - the daily report around midnight.

**Development (B9)**
- **No configuration change.** Dev MariaDB stays as it is (SYSTEM = +02:00).
- B9 adds this section to `docs/operations/DEPLOYMENT_PLAN.md` (documentation only),
  plus a pre-deployment checklist item.
- The existing B1.1 test that the Laravel session is `+02:00` stays.
- A new B9 test asserts that the report "today" (app clock) and `CURDATE()` (session)
  give the same date.

## 8. F1 voided lines: the correction in both apps [P]

### 8.1 Legacy correction: a separate task, approved on its own

- Run **only after** the owner approves it (Q4) and committed **on its own**, before any
  B9 code, as for T1–T7.

**Exact changes (3 queries, no other code)**

| File | Function | Change |
|---|---|---|
| `app/Models/report_model.php` | `query_product_sales` | add `AND i.line_status = 'active'` |
| `app/Models/report_model.php` | `query_cost_by_day` (gross and net profit) | add `AND i.line_status = 'active'` |
| `app/Models/dashboard_model.php` | `get_today_figures` (cost for gross and net today) | add `AND i.line_status = 'active'` |

**Not changed**
- Daily, weekly and monthly sales, which use sale totals that already exclude voids.
- The damaged report and the stock write-off note (adjustments, not sale lines).
- Receipts and the tab view, which already show active lines only.

**Regression test `tests/legacy_reports_fixes_test.php`**
- It refuses any database that does not end in `_test`, as the T1–T7 test does.
- Fixture: a fresh organization with one tab of two lines, one of them voided, settled;
  one POS sale (no void); one cancelled sale.
- Checks:
  - product sales quantity, revenue, cost and profit count only active lines;
  - the voided line is absent and the POS line is unchanged;
  - gross profit = revenue − active cost (the B8 example: 2,966.68, not 2,133.35);
  - net profit follows;
  - dashboard gross and net today follow;
  - daily sales are unchanged (totals already exclude voids);
  - another organization's figures are unchanged;
  - with no voided lines, every figure equals the pre-fix result. This is a "no change
    without voids" control on the same fixture.
- The existing suites must stay green: reference 92/92 (its report fingerprint has no
  voided lines, so its numbers must not change), acceptance 31/31, login 15/15,
  cross-tenant, render.

**Effect on real data:** none today. There are 0 voided lines in `bar_management_db`;
voids only appear after the first table voids.

### 8.2 Laravel

- The builders filter on `line_status = 'active'` from the start, for product sales,
  cost of goods sold and the dashboard cost.
- The parity fingerprint is generated **after** the legacy fix, so both sides show the
  corrected figures.
- `ReportsApiTest` also checks the B8 example (2,966.68).

## 9. Numbers and deliberate differences [P]

**Numbers**
- Exact decimals with `Money`.
- Money values are strings with 2 decimals; average cost has 4.
- Integers stay integers.
- Percentages are rounded to 1 decimal, half up, with 0 when the base is 0 (legacy
  `percent_of`).

**Deliberate differences**

| # | Difference | Why |
|---|---|---|
| V1 | Exact decimals; money as fixed-scale strings | As B7 S7 / B8 U5; removes F4; no displayed value changes |
| V2 | Unknown slug → 404 JSON; a report outside the role → 403 JSON | The API replaces the flash and redirect |
| V3 | `page` / `per_page` (default 12, maximum 500); totals and summary over all rows | Same result as legacy at the default |
| V4 | The response adds `slug`, `kind`, `from`, `to`, `period` and `meta` | The client needs them |
| V5 | Dashboard blocks are not computed for roles that may not see them | F7; authorization on the server (CLAUDE.md §8) |
| V6 | Exports: the same matrix, file names, CSV BOM and XLSX layout; CSV streamed and XLSX built from a temporary file; parity compares the matrix, not the zip bytes | §6.5 |
| V7 | The export audit row is written after authorization and **before** the build, and records failed attempts; an invalid `format` → 422 | §4 |
| V8 | Primary-key tie-breaker appended to the seven tied sort orders | §6.3, F9 |

## 10. Parity plan and fingerprint files [P]

### 10.1 File names (verified, no collision) [V]

| File | Owner | B9 action |
|---|---|---|
| `tests/reference/legacy_report_fingerprint.json` (**existing**, singular) | Written by `tests/legacy_reference_test.php`: row counts and numbers of the 15 reports for its own scenario | **Preserved, never written by B9.** It still has its uncommitted line-ending change and stays out of commits. When `legacy_reference_test.php` is re-run (which rewrites its timestamp), the copy is saved before and restored after, as in B7 and B8 |
| `tests/reference/legacy_reports_dashboard_fingerprint.json` (**new**) | Written by `tests/legacy_reports_dashboard_reference.php` (new) | The B9 parity target |
| `tests/parity/reports_dashboard_scenario.json`, `tests/parity/reports_dashboard_snapshot.php` (new) | Shared by the legacy reference and `ReportsDashboardParityTest` | – |

The other reference files (`legacy_*_fingerprint.json` for master data, inventory and
purchasing, money, sales, tables) are not touched.

### 10.2 Scenario and comparison [P]

About 70 steps, replayed through the real legacy controllers on PHP 8.2 and through
`/api/v1`, **after** the F1 legacy fix.

**Setup**
- Products: expired, expiring soon, below minimum, and two products with the **same name**
  (to show F9).
- Purchases: confirmed, pending and cancelled, partly paid.
- Stock adjustments: damaged, expired, missing, returned.
- Expenses in two categories.
- Customers, including one over the credit limit through a manager override, and two with
  equal debt (F9).
- Sales: cash, split, discount, credit, "Other" customer, a cancelled sale.
- A table tab with a voided line (F1).
- Debt and supplier payments, a deposit, an owner withdrawal.
- Two cash sessions: one closed with a variance, one open.

**Dates:** a fixture writes the same rows on both sides and moves some rows to earlier
days, weeks and months.

**Compared**
- The 15 reports for their default period and for an explicit range, including an
  invalid date and a swap.
- Every column, row, total, summary and note.
- Numbers normalized to the column's scale.
- Tied rows compared as unordered groups (V8).
- Export matrices without the "generated on" line.
- The dashboard for the 4 roles.
- Cash reconciliation expected = stored `expected_closing` for closed sessions.

Legacy PHP 8.2 = 8.4 is checked, as in B4–B8.

## 11. Test plan [P]

| Test | Covers |
|---|---|
| `ReportsApiTest` | Shape, paging (first, middle, past the end, cap 500), date fallback and swap, snapshot "as of", 404, the F1 example, totals identical on every page |
| `ReportsRolesTest` | 4 roles × catalog, 15 reports and the export; refusals run no report query and write no audit (query listener); dashboard blocks per role; guests 401 |
| `ReportsTenancyTest` | Organization B's data never appears in A's reports, exports or dashboard; the export audit row carries A's organization; a request `organization_id` is ignored |
| `ReportsExportTest` | CSV streamed with the BOM and the matrix; XLSX a valid zip with the expected sheet XML; full rows, not a page; one audit row per export, written before the build; 422 for a bad format |
| `ReportsSortingTest` | Tied names and balances come back in id order on every page; no row repeated or skipped across pages |
| `CashLedgerSummariesTest` | `summaries()` equals `summary()` for every session; one query for N sessions |
| `ReportsDashboardParityTest` | §10 against `legacy_reports_dashboard_fingerprint.json` |
| `ReportsBenchmark` (on demand, `RUN_BENCHMARK=1`) | §6.5 targets on a disposable benchmark organization in `umucyo_laravel_test` |
| `tests/legacy_reports_fixes_test.php` (legacy, PHP 8.2) | F1 (§8.1) |
| Existing suites | Laravel full suite including the B6 money tests; legacy reference 92/92, acceptance 31/31, login 15/15, cross-tenant, render, lint, paths, Pint |

There is no concurrency test: B9 writes nothing except the export audit row.

## 12. Database and safety rules for B9 [P]

- No migration, schema change or index.
- No change to the MariaDB configuration (dev or production).
- No write to `bar_management_db`; read-only checks only.
- Laravel runs only on `umucyo_laravel_test` / `umucyo_dev`.
- Writes happen only on disposable copies:
  - the legacy reference and fix test, on `umucyo_live1011_test`;
  - the parity, benchmark and other tests, on `umucyo_laravel_test`.
- The legacy F1 change is limited to the three queries in §8.1, as its own task.
- No commit or push without the owner's explicit request.

## 13. Remaining owner decisions

| # | Question | Recommendation |
|---|---|---|
| Q1 | Approve the 4 endpoints and the file layout (§3), including the `CashLedger::summaries()` addition (§5) | Yes |
| Q2 | Approve the order of checks and the export audit placement (§4: audit after authorization, before the build, failed attempts recorded) | Yes |
| Q3 | Approve the deliberate differences V1–V8 (§9) | Yes |
| Q4 | **Approve the separate legacy F1 task** (§8.1): the 3 query changes plus `tests/legacy_reports_fixes_test.php`, run and committed on its own before the B9 code | Yes, as a separate task and commit |
| Q5 | Approve the performance approach (§6): one-pass totals, key-set chunks, streamed CSV, temporary-file XLSX, `per_page` maximum 500, on-demand benchmark; the composite index deferred to its own schema approval | Yes |
| Q6 | Sorting ties (F9): (a) tie-breaker in Laravel only, parity compares tied rows as groups; (b) also add it to legacy (order-only change, in the F1 task) | **(a)**: keeps the legacy change to F1 |
| Q7 | Time zone (F3, §7): record the production recommendation (`default_time_zone='+02:00'`, OS Africa/Kigali, verification checklist) in `DEPLOYMENT_PLAN.md`; no dev or production configuration change in B9; the legacy `SET time_zone` only as a fallback with its own approval | Yes |
| Q8 | F2 (tab date) and F5 (pending purchases): keep the legacy behaviour and record it in the business catalog | Keep both |
| Q9 | Fingerprint files (§10.1): new `legacy_reports_dashboard_fingerprint.json`; the existing `legacy_report_fingerprint.json` preserved and never written by B9 | Yes |

**Not requested here:**
- commits, push, merge, PR, deployment;
- production or dev MariaDB configuration;
- frontend pages and charts;
- offline sync (B10);
- any schema change or index.

## 14. Next step after final approval

1. **Legacy F1 task** (Q4): the 3 queries and the regression test, run with the legacy
   suites, then stop for the owner's commit request.
2. The B9 legacy parity reference on PHP 8.2 (after F1).
3. `CashLedger::summaries()`, the report builders, exporters, dashboard, endpoints and
   tests, on the copies only; the benchmark.
4. The `DEPLOYMENT_PLAN.md` time-zone section (documentation).
5. The B9 report.

Then stop for owner acceptance.
