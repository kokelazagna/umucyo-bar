# Performance P0: audit and baseline (2026-12-21)

Measured on commit `177dee5`. **No application code, database structure or setting was changed.** P1 starts only after the owner's review.

## 1. Result in short

- Most of the app is fast: at a realistic pace, 100 people in 10 bars gave **0 failures**, a sale took 130 ms (p95 212 ms).
- No N+1 query was found on the 75 routes and pages measured: a list uses 5 to 9 queries, whatever its length.
- **One reliability problem:** when several bars sell at the same moment, a sale can be refused (§4, F1).
- **Three slow places:** the dashboard, stock movements, and some reports. The causes are found; trial queries were 5 to 1,000 times faster.
- On a slow phone, the point of sale reacts late to taps when a bar has many products.
- The server guide sets no database memory and no compression.

## 2. How it was measured

| | |
|---|---|
| Computer | Laptop, Intel i5-1334U, 16 GB, Windows 11, "Balanced" power. The load generator ran on the same computer |
| App | Production copy: no development packages, cached settings, opcache on, PHP 8.4 inside Apache |
| Database | Separate MariaDB 10.11 with 128 MB memory, the default when nothing is set |
| Data | Synthetic: 10 bars, 100 users, 290,000 sales, 870,000 sale lines and stock movements, 476 MB. One bar has 110,000 sales a year (about 300 a day) and 500 products |
| Changed in the copy only | A counter for queries, and the limit of 60 requests a minute lifted |

**Limits.** Windows is not the server: Linux with PHP-FPM will give other numbers, so compare them only with each other. Single measurements move by a
factor of two with the laptop's power state. No network delay, except on the simulated phone (4x slower processor, 1.6 Mbit/s, 150 ms). **Lighthouse is
not installed** and needs approval as a new package; the same browser figures were read directly, so there is no Lighthouse score.

**Phases.** B0-B13 and F0-F7 are built and accepted, each with its report in `docs/reports/`. F8 (switch to the server) is not done; its rehearsal
passed (`F8_CUTOVER_PLAN.md` §8).

## 3. Baseline

### One user, the busy bar (30 requests each, ms)

| Request | p50 | p95 | Queries | Target p95 500 |
|---|---:|---:|---:|---|
| Product list, search | 39-54 | 71-109 | 7 | met |
| Point of sale products, search | 65-107 | 130-162 | 7 | met |
| Sales list / search | 162 / 186 | 181 / 213 | 6 | met |
| Floor | 102 | 121 | 8 | met |
| Customers, suppliers, purchases, expenses, cash | 93-131 | 115-188 | 5-7 | met |
| Offline data (`sync/data`, 159 KB) | 431 | 459 | 11 | met |
| Audit log search | 336 | 462 | 6 | met |
| **Dashboard, today** | **771** | **828** | 23 | **missed** |
| **Dashboard, week / month** | **1,412 / 1,467** | **1,503 / 1,490** | 31 | **missed** |
| **Dashboard, one year** | **2,673** | **2,735** | 31 | **missed** |
| **Stock movements** (first run 1,312 / 1,403) | **2,611** | **2,805** | 6 | **missed** |
| Daily sales report, today | 410 | 525 | 8 | just missed |
| Profit by product, one year | 876-1,578 | 1,508-1,837 | 5-6 | complex report |
| Sign-in | 709 | 894 | - | missed, see F8 |
| Pages (HTML) | 35-201 | 74-272 | 8-11 | met |

### Many users

| Test | Requests | Refused | p50 | p95 | p99 | Requests/s |
|---|---:|---:|---:|---:|---:|---:|
| **Realistic: 100 users, one action every 10-30 s** | 606 | **0** | 101 | 538 | 1,120 | 4.1 |
| Stress: 10 users (all owners), one action a second | 298 | 0 | 348 | 639 | 1,135 | 7.2 |
| Stress: 25 users | 676 | 0 | 156 | 1,302 | 2,436 | 16.2 |
| Stress: 50 users | 1,389 | 132 (9.5 %) | 163 | 1,843 | 2,075 | 32.8 |
| Stress: 100 users | 1,956 | 241 (12.3 %) | 303 | 3,335 | 10,047 | 42.7 |

The mix of roles differs per step, so the steps are not a clean curve. From 50 users the processor is near 100 %: that is where this laptop is full.
All refusals are sales (F1). After every step: sales confirmed = sales stored, no duplicate receipt, no stock below zero, every payment equals its
sale, no line with another bar's product.

### Browser

| | Phone, first visit | Phone, later | Desktop | Target |
|---|---:|---:|---:|---|
| First and largest content | 1.7-2.7 s | 0.4-1.2 s | 0.2-0.9 s | 2.5 s |
| Downloaded, home / point of sale | 252 / 417 KB | 72 / 238 KB | 257 / 417 KB | - |
| Reaction to a tap, point of sale | **1.2 s** | **1.7 s** | 0.14-0.16 s | 0.2 s |
| Layout shift, point of sale and Take an order | - | **0.65-0.69** | 0.02 | 0.1 |
| Layout shift, other pages | 0 | 0-0.06 | 0-0.07 | 0.1 |

## 4. Findings, most important first

| # | Finding | Evidence and cause | Proposal | Structure change | Risk |
|---|---|---|---|---|---|
| **F1** | **Sales refused when bars sell at the same moment** | 27 % of the sales at 50 users and 75 % at 100, in the stress test; 0 of 126 at a realistic pace. All bars share one receipt series (`ReceiptNumbers::next`, kept for the old app) and `receipt_no` is unique across all bars. Two bars take the same number, `CreateSale` gives up after 3 attempts. The cashier sees "Please try again"; nothing wrong is stored. Table rounds use the same series. Offline sales use the same code; not tested in this load | Now: more attempts with a short random wait. At the switch to the server: one series per bar, by removing the old unique key on `receipt_no` (the key per bar exists) | First no, then yes | Receipt numbers are a business rule: owner decision |
| **F2** | **Dashboard 0.8-2.7 s** | 23-31 queries. `DashboardData` compares `DATE(sale_date)`, which no index can serve: all 290,000 sales are read. Cash received today: 266 ms, with a date range **3.5 ms**. Sales today: 49 to **1.7 ms**. Cost of goods today: 75 to **5.4 ms** | Compare with a date range (from 00:00 to before the next day): same rows, same formulas | No | Low; parity tests exist |
| **F3** | **Stock movements 1.3-2.6 s** | The database starts at the products and sorts all 330,000 movements of the bar to show 12. Rows: 1,122 ms, reading movements first **0.7 ms**. Count: 1,031 ms, without the joins **40 ms** | Change the reading order and count without joins, keeping both bar filters on the rows | No | Low; tenant tests |
| **F4** | **Daily sales report, one day: 269-324 ms for 12 rows** | The plan reads half of the sales (`idx_sales_status`) in id order until it finds the day | Same rows in the same order with the date index | No | Low; report parity |
| **F5** | **Point of sale slow on a cheap phone** | All 500 products are drawn, and drawn again for every letter of a search. Clearing the search: 1,272 ms with 500 products, 280 ms with 120. Choosing a unit: 1,448 / 872 ms (4x slower processor) | Draw only what is on the screen; keep search and scanner as they are | No | Low; offline tests |
| **F6** | **The page jumps on a phone** (0.65) | The order panel is pushed down when the products arrive | Reserve the space | No | Low |
| **F7** | **Server guide: no memory and no compression set** | Database memory stays at the default 128 MB, the data of 10 busy bars after a year is 476 MB. With 1 GB the profit query fell from 1,765 to 843 ms. With 16 MB (this laptop's setting) one count of the stock movements was still running after 63 seconds and was stopped. Compression: CSS 94 to 15 KB, scripts 12 to 4 KB | Guide: 1 GB for the database on a 4 GB server; gzip for CSS, JS, JSON and SVG; long caching of `/build` files | No | None for the app |
| **F8** | Sign-in 709 ms | The password check takes 234 ms by design; the rest was not split | **Do not weaken the password check.** Measure again on the server | No | - |

**Checked and good, no change proposed:** the four identity queries per request (1-2 ms each), page sizes of the lists, product and customer search, the
floor, and desktop pages.

**Indexes.** Two trial indexes (`sales` on bar and date, `stock_movements` on bar and date, 24 MB together) were tested in the test database. They add
little once F2 and F3 are done: sales today 1.7 against 2.3 ms. Only a stock movement list filtered on one day gains (59 to 0.3 ms). **None is proposed now.**

**Caching.** Not proposed. The slow figures are money and stock, and they can be computed fast enough without a cache. Redis is not needed.
**Background work.** Not proposed. A full year export was measured in B9 (CSV 7.9 s, XLSX 19.4 s); it streams and needs no queue.

**Not measured:** Linux server, real phones, Lighthouse score, image upload, exports under load, many devices sending offline work at once, switching
organization (a user has one bar at a time in this app), hours of continuous use.

## 5. Proposed phases

| Phase | Content | Accepted when |
|---|---|---|
| **P1** | F1 (more attempts), F2, F3, F4 | Same figures as before in the parity tests; dashboard and movements p95 under 500 ms on this data; no refused sale at 50 users |
| P2 | F5, F6 | Tap under 200 ms and shift under 0.1 on the same simulated phone; offline tests pass |
| P3 | F7 in the server guide (written, §8) | Values checked on the real server (at F8) |
| P4 | Yearly reports and dashboard, only if still slow after F7 (§9) | Same figures, less time |
| P5 | Offline: re-test, with many devices sending at once (§10) | No duplicate, none lost |
| P6 | The same tests again (§11), then on the server | Before and after table |

**Owner decisions:** start P1; F1 at the switch: one receipt series per bar or not; Lighthouse as a development package or not.

The measuring scripts are kept outside the repository, in the notes folder of this project's sessions (`performance-p0`), and can be repeated.

## 6. Phase P1 – built, measured and accepted (2026-12-21)

Same laptop, same test database and same scripts as the baseline. Times are p50 / p95 in ms, 30 calls each (slow pages 5).

| Page | Before | After |
|---|---|---|
| Dashboard, today | 771 / 828 | **55 / 95** |
| Dashboard, this week | 1,412 / 1,503 | **88 / 155** |
| Dashboard, this month | 1,467 / 1,490 | **172 / 244** |
| Dashboard, one year | 2,673 / 2,735 | 2,373 / 2,615 (not solved, P4) |
| Stock movements | 2,611 / 2,805 | **72 / 132** |
| Daily sales report, today | 410 / 525 | **39 / 82** |

| Load, no pauses | Failed before | Failed after | p95 after |
|---|---|---|---|
| 10 users | 0 | 0 of 358 | 213 ms |
| 25 users | 0 | 0 of 903 | 230 ms |
| 50 users | 132 of 1,389 | **0 of 1,717** | 295 ms |
| 100 users | 241 of 1,956 | **0 of 3,309** | 994 ms |

The load now also sends offline sales (one in five of the sales), which the baseline did not. Every confirmed sale was stored (490 of 490, 617 of 617).
Stock below zero 0, duplicate receipts 0, sales with items of another bar 0, sales without equal payment 0, database deadlocks 0.

**What changed**

- **F1, not as proposed.** More attempts would not have helped an offline sale or a waiter's order: inside their transaction the highest number is read
  from an old picture and stays the same. `ReceiptNumbers::issue()` goes on with the next number instead and keeps the work already done. No waiting time needed.
- **F2** `DashboardData`: whole days as a date range. Same formulas.
- **F3** `StockController::movements`: without dates the movements are read first, newest first; with dates the database keeps its own plan, which is faster
  there. The number of rows is counted without the joins when nothing is searched. Both bar conditions stay on the rows.
- **F4** `DailySales`: the date index for periods up to 31 days. Longer periods keep the old plan, because the date index is slower there (one year 0.2 against 314 ms).

No schema, index, package, formula, role or API change.

**Other pages.** The yearly product and profit reports measured slower on this day (gross profit 876 to 1,931 ms). Their code did not change. The changed
yearly dashboard queries were timed old against new in turns and are equal or faster, so the difference is put down to the laptop, not proven by a full old-against-new run.

**Tests.** `PerformanceP1Test` (3): midnight and last second of a day, a number taken five times by another bar, order, count and bar of the movements.
Full suite: 8 skipped, 454 passed (30858 assertions).

**Left:** the yearly dashboard and profit reports (P4); expense codes and purchase references still have the old three attempts, with the same weakness at
a much lower frequency (not seen in the load test, which does not create them); all bars still share one receipt series (owner decision).

## 7. Phase P2 – point of sale on a phone (2026-12-21, accepted D-146)

Simulated phone (390 px, 4x slower processor), 500 products, charger connected. Old and new version measured in turns on the same laptop, 6 rounds, in ms.
A fixed piece of work took 119 ms in the old version's rounds and 111 ms in the new version's, so the laptop was equally fast for both.

| Action | Old, median (slowest) | New, median (slowest) | Target |
|---|---|---|---|
| Choose a unit (adds the product), 24 times | 200 (2,128) | **64** (320) | under 200: median reached |
| Tap a product (opens its units), 24 times | 88 (712) | **56** (240) | under 200: median reached |
| Clear the search, 6 times | 128 (400) | **40** (152) | under 200: reached |
| Type a search, 6 times | 48 (168) | **32** (176) | under 200: reached |
| Open the search, 6 times | 32 (32) | 32 (40) | under 200: reached |
| Tiles drawn at the start | 500 | 60 | |
| Layout shift, point of sale / Take an order | 0.65 / 0.69 | **0.00 / 0.00** | under 0.1: reached |

The slowest single taps in the new version (320 and 240 ms) are still over 200 ms. On battery, with the laptop three to five times slower, choosing a unit
went from 1,208 to 256 ms (median). The layout shift was measured on battery; it does not depend on the speed. A real cheap phone was not measured.

**What changed** (point of sale, Take an order and table tabs share this code)

- **F5** Adding a product no longer draws the tiles again: they show the product, never the order. 60 tiles are drawn at first. Below 1,024 px a button shows
  the next 60, so the order panel under the list stays reachable; on wider screens the list goes on by itself. Search, categories and the scanner work on all products.
- **F6** Below 1,024 px the order panel shows once the first products are there. The rows for categories and count have their height from the start.

**Also in this change, asked by the owner the same day:** a working button keeps its colour and shows a spinner everywhere (scripts set `aria-busy`, but only
buttons drawn as loading had a spinner, so the others went blank); it stays locked until the next page shows (`lib/leave.js`); fields filled in by the
browser keep the app's colours; the password text starts on the left.

**Tests.** "Show more" 22 of 22 (phone and desktop, 150 sample products). Loading button on sign-in, register, forgotten password and platform sign-in, both
themes: passed. The colour of a field filled in by the browser was not tested: a test browser cannot fill fields that way.

| Test | Result |
|---|---|
| Full suite, before the expense fix below | 454 passed, 8 skipped, 0 failed |
| Page tests (`tests/Feature/Frontend`), after it | 117 passed |
| Point of sale (f2a) | 59 of 59, screens 64 of 64 |
| Tables (f2b) | 49 of 49, screens 32 of 32 |
| Products (f4a) | 72 of 72, screens 96 of 96 |
| Inventory and purchases (f4b) | 8 of 8, screens 128 of 128 |
| Offline point of sale (f7a) | 56 of 56 |
| Offline tables and expenses (f7b), with the expense fix | 64 of 64 |

Some passed only when repeated: f2a and f4a first stopped on 30-second page timeouts (busy laptop; the page of the f4a stop loads in 0.24 to 0.57 s); f4b failed
on a dark theme left on its test user; f7a looked for the focus 4 to 14 ms too early (test corrected).

**Found by f7b, older than P2, corrected:** the expense form lost its chosen category when the lists loaded again (connection back, or a saved action sent) while
someone filled it in. `pages/expenses.js` keeps the choice now, and f7b checks it.

## 8. Phase P3 – server guide (2026-12-21, accepted D-147)

`docs/operations/SERVER_SETUP_GUIDE.md` §1, 2, 6 and 9 now hold the performance settings and how to check them. No app code, data or schema changed.
**No server exists yet, so nothing here was checked on Linux**; `nginx -t` and `php-fpm8.4 -t` in the guide do that on the day.

**Measured on the laptop** (test database: 290,000 sales, 330,000 stock movements in the largest bar):

| Database memory | Pages read from disk | Dashboard, one year | Net profit, one year | Speed check (same work) |
|---|---|---|---|---|
| 128 MB (default) | 28,737 | 2,192 ms | 827 ms | 311 ms |
| 1 GB | 8,850 | 1,302 to 1,332 ms | 780 to 838 ms | 1,275 to 1,301 ms |

The laptop was four times **slower** in the 1 GB runs, and the yearly dashboard still won. The other times cannot be compared for that reason. The numbers of
disk reads do not depend on the speed. One bar was asked at a time; more bars at once need more memory.

| Need | Measured | Set in the guide |
|---|---|---|
| PHP memory per request | 4 to 10 MB for the pages measured | 16 requests at once, 60 MB each as a safe estimate |
| Memory for compiled code | 27 of 128 MB, 731 files | 128 MB kept |
| CSS, compressed | 105 to 18 KB | gzip |
| Scripts, compressed | 249 to 96 KB (all pages together) | gzip |
| Fonts | 219 KB, compressed already | no gzip; kept a year like all `/build` files |

## 9. Phase P4 – yearly reports and dashboard (2026-12-21, accepted 2026-12-22)

Database memory 1 GB as in the server guide; one bar with 109,076 completed sales in a year (about 300 a day). Old and new code in turns, median of 7, twice:

| One year | Old | New |
|---|---|---|
| Product sales report, its query and rows | 1,055 / 1,149 ms | **767 / 796 ms** |
| Dashboard figures | 1,135 / 1,258 ms | 1,105 / 1,189 ms |

**Changed:** `ProductSales` adds up per product first and fetches the names after; `DashboardData::figures` reads the sales total and count in one query.
**Same figures:** 4 bars × 4 periods, old against new: 3,407 product rows and every dashboard figure identical. No formula, API or table changed.

**Tried, not used:** other reading orders of the database (hash join, batched access) gave no reliable gain or were slower.

**Later option, needs approval (a change to the tables):** two indexes, `sale_items (sale_id, line_status, cost_total)` and `payments (sale_id, method, paid_at,
amount)`. Tested in the measuring database and removed again: cost of goods 519 to 277 ms, cash payments 260 to 193 ms. They take 31 MB there and add work to
every sale. **Not proposed now:** a year at a glance in about 1.2 s is acceptable for the busiest bar, and today's dashboard does not gain. Look again when the
slow-query log of the real server shows it.

**Tests.** Full suite: 454 passed, 8 skipped, 0 failed; it holds the report and dashboard parity, tenancy, role and export tests.

## 10. Phase P5 – many devices sending offline work at once (2026-12-22, accepted)

The measuring database of P4 (10 bars, 290,000 sales), the new app before and after the change. 90 devices (owner, manager, 4 cashiers and 3 waiters
in each bar) each hold 25 offline actions: sales (cash and Mobile Money), expenses and table orders. All of them start sending at the same moment,
one action per request as the app does. On purpose, about 1 in 10 answers is lost (the device sends again) and 1 in 10 actions is sent twice at the
same moment. Afterwards every device sends its whole queue once more. Script: `p5.mjs` in the notes folder.

| 2,250 actions, everybody at once | Before | After |
|---|---:|---|
| Answer "the server could not process this action" | **371** | **0** |
| Actions still not through after 8 tries | 18 | 0 |
| Refused, shown under Needs attention | 2 table orders | 1 sale ("Please try again"; sent again it was accepted) |
| Stored twice | 0 | 0 |
| Lost | 0 | 0 |
| Time for all queues | 62 s | 55 s |

Checked in the database after each run: one sync record per action, every accepted sale, expense and order line stored once, payments equal
to what was paid, a cash row for every cash sale, no duplicate receipt, no stock below zero, stock equal to the last movement, nothing in
another bar. The second sending of every queue created nothing new.

**Causes found** (server log of the run before): two bars taking the same expense number at the same moment (`EXP-0021`; most of the failures),
and database deadlocks between sales and table orders of the same bar.

**Changed**
- `LegacyCodes::issueExpense`: a taken expense number goes on with the next one, as receipt numbers do since P1. The old three attempts did not
  help inside an offline item, which reads the highest number from an old picture.
- `ProcessSyncItem`: a deadlock or lock timeout undoes the whole item, its key included, and runs it again, up to 3 times. Because everything is
  undone first, nothing can be stored twice.

No schema, formula, role, API or app page changed.

**Left:** one sale in 2,250 was still refused once with "Please try again"; it is listed under Needs attention and the Retry button sends it safely
with the same key. Online pages (not offline) can still meet a deadlock at the same rate as before; at a realistic pace none was seen in P1.

**Tests.** Full suite: 456 passed, 9 skipped, 0 failed (new: `PerformanceP5Test`, 2). On demand: `SyncConcurrencyTest` 2 passed, with the new check that an item hit by a deadlock runs again and counts once.

## 11. Phase P6 – the same tests again (2026-12-22, laptop part)

Same laptop, same measuring data and the same scripts as the baseline (§2), with the app of commit `cece8d6` (P1 to P5). Database memory 128 MB as in
the baseline, so the numbers compare; the server guide sets 1 GB (§8). The offline browser test ran at the same time as the first measurement of every
route, so the smallest pages read about 100 ms slower than they are.

### One user, the busy bar (p50 / p95, ms)

| Request | Before (P0) | After (P6) |
|---|---|---|
| Dashboard, today | 771 / 828 | **96 / 302** |
| Dashboard, this week | 1,412 / 1,503 | **267 / 299** |
| Dashboard, this month | 1,467 / 1,490 | **342 / 469** |
| Stock movements | 2,611 / 2,805 | **199 / 235** |
| Stock movements, today | 1,702 / 1,772 | **195 / 229** |
| Daily sales report, today | 410 / 525 | **82 / 107** |
| Offline data (`sync/data`) | 431 / 459 | **101 / 125** |
| Routes with p95 over 500 ms | 11 of 75 | **5 of 75** |

The 5 left are the one-year views (alone, 5 calls each): dashboard 2,673 / 2,735 before, 2,370 / 2,500 after; product sales 1,578 / 1,837 before,
1,820 / 2,339 after; gross profit 876 / 1,508 before, 864 / 1,004 after; net profit 881 / 1,096 before, 848 / 860 after; daily sales 610 / 708 before,
660 / 734 after. With 128 MB they wait for the disk; with the 1 GB of the server guide the yearly dashboard took 1.2-1.3 s and the product report 0.8 s (§8, §9).

### Many users

| Test | Before (P0) | After (P6) |
|---|---|---|
| Stress, 50 users, no pauses | 132 of 1,389 refused, p95 1,843 ms | **0 of 1,254**, p95 382 ms |
| Stress, 100 users, no pauses | 241 of 1,956 refused, p95 3,335 ms | **0 of 2,014**, p95 924 ms |
| Realistic, 100 users | 0 of 606 refused, p95 538 ms | 0 of 312 refused, p95 282 ms |
| 90 devices sending offline work at once (P5) | 371 "could not process" | **0** |

After every run: every confirmed sale stored, no duplicate receipt, no stock below zero, no sale with items of another bar, every payment equal to its sale.

### Phone (P2, simulated slow phone, same scripts)

Point of sale: choose a unit 200 to 64 ms, tap 88 to 56 ms, clear the search 128 to 40 ms; layout shift 0.65 to 0.00.

### Tests

Full suite 456 passed, 9 skipped, 0 failed; offline browser test (tables and expenses) 64 of 64.

### Left for the server (the second part of P6)

On the real server, after the steps of the server guide: the same route, load and offline scripts against a copy of the data there, the checks of
the guide (memory, compression, caching, slow-query log), and real phones. Lighthouse is still not installed (needs approval).
