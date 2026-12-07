# B8 – Tables and tabs: implementation report

**Date:** 2026-12-07 (built 2026-12-04 → 2026-12-07). **Status:** built and tested on the
copies, **accepted by the owner on 2026-12-07 ("Accept B8", D-032)**, including U8, U9 and
R1. Nothing is committed or pushed.

**Decisions:** D-031 (P-032 … P-036), from `B8_TABLES_DESIGN_PROPOSAL.md`.

**Labels:**
- **[V]** verified by a test run or a query on 2026-12-07.
- **[A]** assumption.

## 1. Summary

- **19 endpoints** under `/api/v1`: areas and tables (settings), open tabs, tab detail,
  open, draft lines (add, update, remove, clear), serve, settle, close, and the manager
  actions void, transfer and merge.
- **Reuse:** B5 `StockLedger`, B6 `CashLedger`, B7 receipt numbers and credit rules. No
  second ledger.
- **Parity with the real legacy controllers [V]:**
  - **127/127 steps** and **17/17 end-state tables**;
  - legacy PHP 8.2 and PHP 8.4 give the same reference.
- **Concurrency, with real parallel processes [V]:** 3 runs in a row, all passed.
  - 4 opens of one table at the same time → 1 session.
  - 4 serves of one round → stock deducted once.
  - 4 settles with one key → 1 payment and 3 × 409.
  - 2 settles with different keys → 1 closes the bill and the other is refused.
  - A→B and B→A merges at the same time → 1 merge and no deadlock.
- **Laravel tests [V]:** 164 passed, 3 skipped. The skips are the known B1 skip plus the
  B7 and B8 on-demand concurrency tests.
- **Legacy suites [V]:**
  - reference 92/92, acceptance 31/31, login 15/15;
  - table fixes 20/20;
  - cross-tenant 41 passed plus the known C5;
  - render clean.
- **Legacy fixes T1–T7 (P-035)** are in both apps.
- **No schema change.** The real database is untouched (§8).
- **Three small differences found while building** (§7: U8, U9, R1): accepted with B8
  (D-032).

## 2. Files

### Laravel (`platform/`), new

| File | Role |
|---|---|
| `app/Support/Tables/Floor.php` | Tenant-scoped reads and row locks: table (via its area), session, open sale; totals, payment and line counts |
| `app/Support/Tables/TabKeys.php` | P-033 idempotency: claim, finish, duplicate 409, request hash |
| `app/Support/Tables/SettleInput.php` | The settlement as legacy reads it, plus the hash input |
| `app/Actions/Tables/OpenTab.php` | W12 open (table row locked, U2) |
| `app/Actions/Tables/AddDraftItem.php`, `UpdateDraftItem.php` | W13 draft rounds (add, update, remove, clear); no stock and no audit, as legacy |
| `app/Actions/Tables/ServeRound.php` | W14 serve: deducts once at the frozen average cost; receipt retry |
| `app/Actions/Tables/VoidServedItem.php` | W15 void (manager), restock at the frozen cost, T4 |
| `app/Actions/Tables/SettleTab.php` | W16 settle: partial, split, credit, override, discount (T1–T3), close |
| `app/Actions/Tables/TransferTab.php`, `MergeTabs.php`, `CloseEmptyTab.php` | W17 transfer, merge (T7), close (T5, T6) |
| `app/Http/Requests/Tables/{TabRequest, AddDraftItemRequest, SettleTabRequest, AreaRequest, TableRequest}.php` | Route records 404 first, then the controller-level legacy checks |
| `app/Http/Controllers/Tables/{FloorController, TableSessionController}.php` | Areas and tables; tabs (every write answers the tab detail, U7) |
| `app/Policies/{BarAreaPolicy, BarTablePolicy, TableSessionPolicy}.php` | Abilities plus the organization check |

### Laravel (`platform/`), modified

- **`routes/api.php`:** the 19 routes.
  - `GET` areas and tables: any member.
  - Writes to areas and tables: `can:settings.manage`.
  - Tabs: `can:tables.serve`.
  - Void, transfer and merge: `can:tables.manage`.

### Tests, new

- **Laravel:**
  - `platform/tests/Feature/Tables/{TablesFixtures, TablesApiTest, TablesRolesTest, TablesTenancyTest, TablesParityTest, TablesConcurrencyTest}.php`;
  - `platform/tests/Concurrency/table_worker.php`.
- **Parity harness:**
  - `tests/parity/tables_scenario.json`;
  - `tests/parity/tables_snapshot.php`;
  - `tests/legacy_tables_reference.php`;
  - `tests/reference/legacy_tables_fingerprint.json` (PHP 8.2).
- **Runner extension:** `tests/parity/legacy_action_runner.php` gains a whitelisted
  `session.table_tokens` (the one-time form tokens a table page sets). The change is
  additive.
- **Legacy fixes test:** `tests/legacy_tables_fixes_test.php`. It has 20 checks and
  refuses any database whose name does not end in `_test`.

### Legacy (P-035, T1–T7)

- **`app/Services/table_service.php`:**
  - settle refuses a negative discount (T1) and an overpayment (T2);
  - settle keeps the stored discount when none is given (T3);
  - void refuses a total below the amount paid (T4);
  - close accepts a tab with every line voided and cancels its empty sale (T5), and
    closes its draft round (T6);
  - merge adds the source discount (T7).
- **`app/Controllers/table_controller.php` and `app/Services/sync_service.php`:** a
  non-manager passes `null` (T3).
- **`app/Views/tables/session.php`:** the discount field shows the stored discount (T3).

### Docs

- `DECISIONS.md`: D-030, D-031 and P-032 … P-036.
- `PROJECT_STATUS.md`, `CLAUDE.md` §2, `B2_B12_EXECUTION_MAP.md`,
  `FEATURE_PARITY_MATRIX.md`, `platform/README.md`.
- This report.

## 3. Endpoints

| Method and URI | Ability | Success |
|---|---|---|
| `GET /api/v1/areas` | any member | 200 |
| `POST /api/v1/areas`, `PUT /api/v1/areas/{area}` | `settings.manage` | 201 / 200 |
| `GET /api/v1/tables` | any member | 200: the floor with the active staff |
| `POST /api/v1/tables`, `PUT /api/v1/tables/{table}` | `settings.manage` | 201 / 200 |
| `GET /api/v1/table-sessions` | `tables.serve` | 200: the open tabs with balances |
| `POST /api/v1/table-sessions` | `tables.serve` | 201: tab detail |
| `GET /api/v1/table-sessions/{session}` | `tables.serve` | 200: tab detail (bill, lines, payments, drafts, rounds) |
| `POST /api/v1/table-sessions/{session}/items` | `tables.serve` | 201 (optional `client_id`) |
| `PUT` / `DELETE /api/v1/table-sessions/{session}/items/{item}` | `tables.serve` | 200 |
| `DELETE /api/v1/table-sessions/{session}/items` | `tables.serve` | 200 (clear the draft round) |
| `POST /api/v1/table-sessions/{session}/serve` | `tables.serve` | 200, plus `served`, `sale_id` and `receipt_no` |
| `POST /api/v1/table-sessions/{session}/settle` | `tables.serve` | 200, plus `settlement` (required `client_id`) |
| `POST /api/v1/table-sessions/{session}/close` | `tables.serve` | 200 |
| `POST /api/v1/table-sessions/{session}/void`, `/transfer`, `/merge` | `tables.manage` | 200 |

**Errors:**
- **401:** a guest.
- **403:** the wrong role. This is checked before validation.
- **404:** another organization's id in the URL (U6).
- **409:** a duplicate key.
- **422:** the legacy messages, in the legacy order.

**Cost columns:** `unit_cost`, `cost_total` and `unit_cost_snapshot` are returned only to
owners and managers (P-036, as P-030).

## 4. Idempotency and locks (P-033) [V]

**Idempotency**
- Settle needs a `client_id`. Adding a draft line accepts one (optional).
- The key is inserted into `sync_log` first in the transaction, with action type
  `table_settle_online` or `table_draft_add_online`.
- A resend answers 409 with the original `ref_id`. A key reused for a different request
  gets its own message.
- A failed request rolls back its key, so the same key can be retried.

**Lock order**
1. tables (ascending);
2. sessions (ascending);
3. open sales;
4. products (ascending);
5. customer;
6. cash session last, re-checked (U3).

**Evidence**
- **API tests:** duplicates.
- **Tenancy test:** a foreign key → 409 with no data.
- **Parity:** two settle resends are "conflict" on both sides. Legacy's one-time
  `table_settle` token gives the same refusal.
- **Concurrency test:** five races (§1), each passed 3 times in a row.

## 5. Parity [V]

**Scenario:** `tests/parity/tables_scenario.json`, 127 steps.
- **Setup:** products, a purchase (average cost 833.3333) and customers.
- **Settings:**
  - areas: role, name length, duplicate, rename;
  - tables: code, capacity, duplicate code, upper-case codes, deactivate, generic
    update message;
  - one table set out of service (fixture).
- **Open:** role, inactive table, out of service, already open (the session number is
  normalized), unknown waiter, owner.
- **Draft lines:**
  - quantity, inactive product, wrong unit, no price;
  - add, update, remove, clear;
  - changing a line that was already served.
- **Serve:**
  - not enough stock (after a partial deduction inside the rolled-back transaction);
  - a product made inactive (fixture);
  - nothing left to serve;
  - a successful serve.
- **Void:** role, reason, line already void, T4.
- **Settle:**
  - no cash session;
  - mobile money without a reference;
  - overpayment (T2);
  - a cashier discount, ignored (T3);
  - a resend (conflict);
  - a discount below the amount paid;
  - a negative discount (T1);
  - credit refusals: limit 0, inactive customer, over the limit, a cashier override;
  - the manager override;
  - drafts still open;
  - split cash and bank;
  - an "Other" customer;
  - a closed tab.
- **Transfer:** role, reason, same table, out of service, inactive table, success.
- **Merge:**
  - role, same tab, reason;
  - two bills with the source discount (T7) and the source drafts;
  - a source with no bill;
  - a source already closed.
- **Close:**
  - refused while there is a bill;
  - an empty tab;
  - a tab that is already closed;
  - a tab with every line voided (T5).

**End-state tables compared (17):**
- `bar_areas`, `bar_tables`;
- `table_sessions`, `orders`, `order_items`;
- `sales`, `sale_items`, `payments`, `stock_movements`, `products`;
- `cash_sessions`, `cash_transactions`;
- `customers`, `customer_debts`;
- `audit_logs`.

All 17 are identical to the last stored digit.

**Normalized values:**
- the run token, including upper-case table codes;
- receipt numbers;
- database ids inside texts: "session #", "line #", and "round #" (an `orders` id);
- user ids, replaced by role names.

`sync_log` is not compared, because only Laravel writes it.

**Legacy runs:**
- **PHP 8.2** (the legacy writer) writes the fingerprint.
- **PHP 8.4:** steps and snapshot are identical.

**Test harness note:** the replay clears the in-memory rate-limit counters before each
step, because 127 steps exceed the per-user API limit of 60 per minute. The limit itself
is covered by `ApiHardeningTest`.

## 6. Tests [V]

| Suite | Result |
|---|---|
| `php artisan test` (PHP 8.4.28, `umucyo_laravel_test`) | **164 passed, 3 skipped**, 23,364 assertions (B7: 153 + 2) |
| `TablesApiTest` | 7 passed |
| `TablesRolesTest` | 2 passed: 4 roles × every endpoint, role checked before validation, cost columns, guests 401 |
| `TablesTenancyTest` | 1 passed: foreign session, table, area, line, customer and waiter; nothing written |
| `TablesParityTest` | 1 passed: 127 steps, 17 tables |
| `TablesConcurrencyTest` (`RUN_CONCURRENCY=1`) | 1 passed (40 assertions), 3 runs in a row |
| `legacy_tables_fixes_test.php` (PHP 8.2) | 20/20 (T1–T7) |
| `legacy_reference_test.php` | 92/92. Afterwards its report fingerprint was restored; only the timestamp had changed |
| `cross_tenant_test.php` | 41 passed, 1 known C5, 0 new |
| `console_login_test.php` | 15/15 |
| `acceptance.php` | 31/31 |
| `render.php` | all screens rendered cleanly |
| `scripts/lint.php` (PHP 8.2) | 139 files clean, except the pre-existing `tests/_test_head3.php` |
| New legacy harness files, `php -l` on 8.2 and 8.4 | clean |
| `verify-case-sensitive-paths.php` | passed |
| Pint (`--test`) | passed |
| `route:list` (areas, tables, table-sessions) | 19 routes |
| Protected files | unchanged against `HEAD` |

## 7. Findings and open points

| # | Point | Status |
|---|---|---|
| T1–T7 | Legacy business findings | **Fixed in both apps (P-035)**, tested by `legacy_tables_fixes_test.php` and by parity |
| T8 | Global uniques `uq_area_name` / `uq_table_code` | Not in B8 (P-036). Waits for migration 004. Laravel answers the same "already exists" message as legacy |
| T9, T12 | A `reserved` table can be opened. `cash_session_id` is set only when the final settlement has cash | Kept as legacy (P-036). Parity compares `cash_session_id` |
| T10, T11 | Foreign table or area update; "Other" customer created outside the transaction | Covered by U6 (404, no audit) and U4 (customer created inside the settle transaction) |
| T13 | Two opens of one table at the same instant | **Now measured** for Laravel: the table row is locked (U2), and 4 simultaneous opens give 1 session. Legacy is unchanged and was not measured |
| **U8 (new)** | Merge notes and `cancel_reason` are cut to 255 characters (the column size). Legacy passes the whole text; what MariaDB then does depends on the SQL mode [A, not measured] | **Accepted** (D-032; technical, no business change) |
| **U9 (new)** | A manager settle **without** a `discount` field keeps the stored discount. The legacy form always sends one, pre-filled since T3. The API makes it optional | **Accepted** (D-032) |
| **R1 (new)** | Settle payment references are cut to 60 characters (the column size) | **Accepted** (D-032; technical) |

**Environment note:** on 2026-12-07, MariaDB 10.11 (3307) was not running after a
reboot. It was started with XAMPP's own command (`mysqld --defaults-file=mysql\bin\my.ini
--standalone`, as in `mysql_start.bat`). No configuration was changed.

## 8. Database safety [V]

- **Real `bar_management_db`, read-only queries only:**
  - 31 tables, 76 FKs;
  - no Laravel tables;
  - no parity organizations;
  - no `table_*_online` keys.
- **Frozen MariaDB 10.4:** not touched.
- **`umucyo_live1011_test`** (disposable copy):
  - parity organizations 83–86, from the B8 reference runs;
  - the B8P and LTF rows of the earlier legacy probe and fixes test, in organization 1.
- **`umucyo_laravel_test`:**
  - other tests run in transactions and leave nothing;
  - the 3 on-demand concurrency runs left 3 test organizations, by design. Sales are
    never deleted.
- **No migration, no schema change, no dual write.** Legacy stays the only production
  writer.

## 9. Git state

- **Branch:** `phase-4-b1-laravel-foundation`, HEAD `7aec28f`, in sync with origin.
- **Uncommitted:**
  - the B8 files of §2;
  - the legacy fixes T1–T7 and their test;
  - the docs;
  - `tests/reference/legacy_report_fingerprint.json` (line endings only, as before).
- Nothing pushed.

**Suggested commits** (when approved):
1. Legacy T1–T7:
   - `app/Services/table_service.php`, `app/Controllers/table_controller.php`;
   - `app/Services/sync_service.php`, `app/Views/tables/session.php`;
   - `tests/legacy_tables_fixes_test.php`.
2. B8:
   - the platform files and tests;
   - the parity harness and fingerprint;
   - the runner extension;
   - the docs.

## 10. Acceptance matrix

| Requirement | Evidence | Status |
|---|---|---|
| W12 open (one session per table, also concurrently) | Parity, concurrency | ✅ |
| W13 draft rounds (no stock, no audit) | Parity (`order_items`, `stock_movements`) | ✅ |
| W14 serve (stock deducted once at the frozen cost, also concurrently) | Parity, concurrency | ✅ |
| W15 void (manager, restock, T4) | Parity, fixes test | ✅ |
| W16 settle (partial, split, credit, override, discount, idempotent) | Parity, API, concurrency | ✅ |
| W17 transfer, merge, close (T5–T7; no merge deadlock) | Parity, concurrency | ✅ |
| Areas and tables (settings) | Parity, roles, tenancy | ✅ |
| Roles and cross-tenant | Roles and tenancy tests | ✅ |
| No schema change; real database untouched | §8 | ✅ |
| Owner acceptance | "Accept B8", 2026-12-07 (`DECISIONS.md` D-032) | ✅ |

## 11. Owner decisions

1. ~~Accept B8, including U8, U9 and R1 (§7).~~ Accepted 2026-12-07 (D-032).
2. Commit the legacy T1–T7 fixes and B8 (two commits, as for B7).
3. Push when wanted.
