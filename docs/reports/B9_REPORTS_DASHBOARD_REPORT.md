# B9 – Reports and dashboard: implementation report

**Date:** 2026-12-07 · **Branch:** `phase-4-b1-laravel-foundation` (on top of `6141520`, legacy F1)
· **Status:** built on the copies and **accepted by the owner on 2026-12-07** ("Accept B9", D-037,
including W1–W4). Nothing committed or pushed.

Design: `docs/reports/B9_REPORTS_DASHBOARD_DESIGN_REPORT.md` (revision 2, approved D-035,
P-037…P-045). Labels: **[V]** verified by a run on 2026-12-07, **[R]** read from code.

## 1. Summary

- **4 endpoints** under `/api/v1` (P-037), all inside `auth:sanctum` + `tenant`:

  | Method and path | Access |
  |---|---|
  | `GET /reports` | the catalog of the reports the role may open (`reports.sales_money` or `reports.stock`, else 403) |
  | `GET /reports/{slug}` | unknown slug 404, then the report's ability (403); `from`, `to`, `page`, `per_page` (12, max 500) |
  | `GET /reports/{slug}/export?format=xlsx\|csv` | as above, then format (422), period, the `report_export` audit row, then the file |
  | `GET /dashboard` | `dashboard.view`; each block only for the roles allowed to see it |

- **15 reports**, with the legacy columns, rows, totals, summaries, notes and periods.
- **Parity with the real legacy report and dashboard functions [V]:**
  - 24 report requests (JSON and CSV) plus the dashboard;
  - legacy on PHP 8.2 = PHP 8.4.
- **Tests [V]:**
  - Laravel 179 passed / 4 skipped (B8: 164 / 3; the new skip is the on-demand benchmark);
  - all legacy suites green.
- **Benchmark [V]:** one year of a busy outlet (110,000 sales) meets every target.
- **No schema change, no index, no MariaDB configuration change, no legacy change** (the F1
  legacy fix is the separate commit `6141520`).

## 2. Files

### Laravel (`platform/`), new

| File | Role |
|---|---|
| `app/Reports/ReportCatalog.php` | The 15 slugs: title, group, kind (range/snapshot), default period, ability, builder |
| `app/Reports/ReportPeriod.php` | Legacy period rules: defaults (today, month, 8 weeks, year), invalid dates fall back, `from > to` swaps, snapshot label "as of today" |
| `app/Reports/ReportBuilder.php`, `KeysetReport.php` | Base classes: columns, rows, sums, `finish()` (totals, summary, notes) |
| `app/Reports/ReportRunner.php` | One page plus totals over all rows; `meta {total_rows, page, per_page}` |
| `app/Reports/Tally.php`, `Values.php` | Exact sums (integer cents fast path, `Money` otherwise); legacy rounding and `percent_of` |
| `app/Reports/Keyset.php` | Key-set chunks of 1,000 rows for exports |
| `app/Reports/Builders/*` (15 reports + `GroupedSales`) | One class per report |
| `app/Reports/Export/ReportMatrix.php`, `CsvWriter.php`, `XlsxWriter.php` | The legacy export matrix; streamed CSV with BOM; XLSX from a temporary file (`ZipArchive`) with the legacy styles |
| `app/Support/Dashboard/DashboardData.php` | The legacy dashboard figures |
| `app/Http/Controllers/Reports/ReportController.php`, `DashboardController.php` | The 4 endpoints |

### Laravel, modified

- `app/Services/CashLedger.php`: `summaries(iterable $sessions)` (one grouped query) and
  `summary()` both build through one private `build()`; `summary()` keeps its signature and
  results (B6 tests green).
- `routes/api.php`: the 4 routes.

### Tests, new

| File | Tests |
|---|---|
| `tests/Feature/Reports/ReportsFixtures.php` | Shared helpers |
| `ReportsApiTest` | 6: exact business day with a voided line left out (F1); pages keep the totals of all rows; date fallback and swap; tied rows in id order on every page; catalog per role; `summaries()` = `summary()` in one query; report expected = stored `expected_closing` |
| `ReportsRolesTest` | 4: every role × every report × show and export (with audit counts); a refused request runs no report query and writes no audit (query listener, with a positive control); dashboard blocks per role; guests 401 and suspended members 403 |
| `ReportsExportTest` | 3: CSV matrix with every row and BOM; valid XLSX with the legacy parts; snapshot file names and the XLSX row count known before writing |
| `ReportsTenancyTest` | 1: reports, exports and dashboard show only the session organization |
| `ReportsDashboardParityTest` | 1: §4 |
| `ReportsBenchmarkTest` | 1, on demand (`RUN_BENCHMARK=1`): §5 |
| `tests/parity/reports_dashboard_snapshot.php` (repo root) | The shared fixture, the 24 requests and the normalizers |
| `tests/legacy_reports_dashboard_reference.php` (repo root) | Legacy side; refuses non-`_test` databases |
| `tests/reference/legacy_reports_dashboard_fingerprint.json` | The parity target (P-045) |

### Docs

- `docs/operations/DEPLOYMENT_PLAN.md` §7: time zone (P-043), documentation only.
- This report, `DECISIONS.md` (D-036), `PROJECT_STATUS.md`.

## 3. Checks, audit and roles [V]

- **Order (P-038):**
  1. authentication and membership;
  2. the route ability;
  3. the slug (404);
  4. the report's ability (403);
  5. the format (422);
  6. the period;
  7. the `report_export` audit row, with the organization from `TenantContext`;
  8. the build.
- A refused request writes no audit row and runs no report query (tested with a query
  listener).
- **Abilities:**
  - `reports.sales_money` (manager): sales, profit, purchases, expenses, cash, debts;
  - `reports.stock` (manager, stock manager): stock balance, low stock, expired, damaged;
  - the owner passes every check.
- **Dashboard blocks (V5):**

  | Block | Roles |
  |---|---|
  | Today's figures and the 7-day chart | `reports.sales_money` (manager) |
  | Recent sales | `sales.view` (manager, cashier) |
  | Stock value at cost | `reports.stock` (manager, stock manager) |
  | Product count, stock units, low stock, categories, open cash session | every role with `dashboard.view` |

  A block a role may not see is `null` and is **not computed**.

## 4. Parity [V]

- **Legacy side:** `tests/legacy_reports_dashboard_reference.php` writes the shared fixture
  in a fresh organization of `umucyo_live1011_test` and calls the real legacy functions:
  `run_report`, `report_default_dates` with the controller date rules, `report_to_matrix`
  with `fputcsv`, and the dashboard functions. Its rows stay in that disposable test copy
  (one new organization per run; the last run used organization 100), as the B5–B8 parity
  organizations do (P-022). The Laravel side rolls back (`DatabaseTransactions`).
- **Laravel side:** the same fixture in `umucyo_laravel_test`; `/api/v1` JSON with
  `per_page=500`, the CSV export, and the dashboard as owner.
- **Compared:** for each of the **24 requests** (the 15 reports on their default period and
  on explicit ranges, an invalid date and a swapped range):
  - every column, row, total, summary and note;
  - `from`, `to`, the period label and the row count;
  - the full CSV matrix.
  Then the dashboard.
- **Normalized:** numbers to the column scale; the run token; dates near today as `T±n`;
  cash session ids as ordinals; tied rows as unordered groups (V8, P-042); the "generated on"
  line.
- **Result:** 77 assertions, all equal. The legacy reference gives identical output on
  PHP 8.2.12 and PHP 8.4.28 (the committed file is the PHP 8.2 run, regenerated 2026-12-07
  with the same result).

## 5. Performance (P-041) [V]

`ReportsBenchmarkTest` on `umucyo_laravel_test`, inside a rolled-back transaction: one year of a busy outlet, seeded in
6.0 s (110,000 sales, 330,000 lines, 110,000 payments). Run 2026-12-07 on this laptop.

| Measure | Result | Target |
|---|---|---|
| `daily_sales` page over the year (HTTP) | 0.77 s (110,000 rows behind the page) | < 2 s |
| `product_sales` page | 1.02 s | < 2 s |
| `gross_profit` page (365 days) | 0.89 s | < 2 s |
| `weekly_sales` / `monthly_sales` page | 0.14 s / 0.17 s | < 2 s |
| `daily_sales` full CSV | 7.85 s, 10.8 MB, 2.4 MB peak PHP memory (8.73 s over HTTP) | < 30 s, < 128 MB |
| `daily_sales` full XLSX | 19.40 s, 3.9 MB, 2.4 MB peak PHP memory | < 30 s, < 128 MB |

- The four date-row reports (`daily_sales`, `purchases`, `damaged`, `daily_expense`) page
  with a SQL aggregate for the totals and an `OFFSET/LIMIT` window for the rows. Exports read
  every row in key-set chunks.
- The other reports sum all rows in one pass and keep only the page.
- The composite index `sales (organization_id, status, sale_date)` stays deferred (P-041).

## 6. Differences from the design (for acceptance)

| # | Difference | Why |
|---|---|---|
| **W1** | **Parity uses a shared fixture**, not ~70 steps replayed through the legacy controllers (design §10.2). Both sides insert the same rows (sales with a voided tab line, a cancelled and an open sale, every cash transaction type, purchases in every state, adjustments, expenses, debts and repayments, two products with the same name). The reports are still produced by the real legacy functions | B4–B8 already prove that the write workflows produce these rows; the fixture pins the dates and covers every report branch, and it runs in seconds |
| **W2** | **Page totals of the four date-row reports come from a SQL `SUM`** of `DECIMAL` columns, not from summing the rows in PHP | Needed for the 2 s target on 110,000 rows (6.9 s before, 0.77 s after). Exact, and equal to the legacy totals in parity |
| **W3** | **Dashboard counts for every role.** Design §1.4 listed "products registered" and "total stock units" for manager and stock manager only. The legacy view shows both to every role; only the link to the products page depends on the role (`app/Views/dashboard/index.php:10-11`). B9 follows legacy | Parity with the real behaviour |
| **W4** | The dashboard parity compares the owner view; the per-role blocks are tested in `ReportsRolesTest` | The role rules are Laravel authorization (V5), not legacy output |

## 7. Tests run [V] (2026-12-07)

**Laravel** (`umucyo_laravel_test`, PHP 8.4.28)

| Run | Result |
|---|---|
| Full suite | **179 passed, 4 skipped** (24,001 assertions, 218 s). Skipped: the on-demand concurrency tests and the benchmark |
| B9 tests | 15 passed + benchmark (on demand) |
| Benchmark (`RUN_BENCHMARK=1`) | passed (15 assertions) |
| Pint on the B9 files | 2 import-order fixes applied, then clean |

**Legacy** (`umucyo_live1011_test` on 3307, PHP 8.2.12)

| Run | Result |
|---|---|
| `scripts/lint.php` | no syntax errors |
| `scripts/verify-case-sensitive-paths.php` | passed |
| `tests/cross_tenant_test.php` | 41 passed, 1 known audit finding (C5), 0 new |
| `tests/legacy_reference_test.php` | 92 / 92 (fingerprint file saved and restored) |
| `tests/console_login_test.php` | 15 / 15 |
| `tests/acceptance.php` | 31 / 31 |
| `tests/render.php` | all screens rendered |
| `tests/legacy_tables_fixes_test.php` | 20 / 20 |
| `tests/legacy_reports_fixes_test.php` | 29 / 29 |
| `tests/legacy_reports_dashboard_reference.php` | 24 requests + dashboard written |

**Not run:** browser tests (no frontend in B9).

## 8. Database and safety [V]

- No migration, schema change, index or MariaDB configuration change.
- Laravel ran only on `umucyo_laravel_test`; the legacy tests only on `umucyo_live1011_test`.
  `bar_management_db` was not touched.
- The reports are read-only. The only write is the `report_export` audit row (tenant from the
  session), and the export's temporary XLSX file, deleted after sending.
- Tenant scoping: every query filters on the session organization, including subqueries
  (`CustomerDebt` oldest debt) and the grouped cash query; tested in `ReportsTenancyTest`.
- The six protected files are unchanged against `HEAD`.
- `tests/reference/legacy_report_fingerprint.json` keeps only its old line-ending change.

## 9. Git state

Uncommitted: the files of §2, plus `tests/reference/legacy_report_fingerprint.json`
(kept out of commits). `6141520` (legacy F1) is committed and not pushed.

## 10. Owner decisions

1. Accept B9, including W1–W4.
2. Then, on request: commit B9 (one commit; the fingerprint file stays out) and push
   `6141520` and the B9 commit.
