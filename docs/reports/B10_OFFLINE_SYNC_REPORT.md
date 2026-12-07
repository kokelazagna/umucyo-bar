# B10 – Offline sync API: implementation report

**Date:** 2026-12-07 · **Branch:** `phase-4-b1-laravel-foundation` (on top of `ba73d85`)
· **Status:** built and tested on the copies, **accepted by the owner on 2026-12-07** ("Accept B10",
D-042, including Z1 and Z2). Nothing committed or pushed.

Design: `docs/reports/B10_OFFLINE_SYNC_DESIGN_PROPOSAL.md`, approved 2026-12-07 ("Approve as
recommended", D-040, P-046…P-051). Labels: **[V]** verified by a run on 2026-12-07, **[R]** read
from code.

## 1. Summary

- **Legacy fixes Y1–Y3 (P-049)** in `app/Services/sync_service.php` only (no protected file),
  with the regression test `tests/legacy_sync_fixes_test.php`: **28 / 28** pass; **16** of the 28
  checks fail on the `HEAD` code [V]. To be committed on its own, before B10, as for F1 and T1–T7.
  - **Y1:** role check per action before it runs (pos_sale and table actions: manager or cashier;
    expense_create: manager; owner always). Refused → `rejected`, "You do not have permission for
    this action." The snapshot sends customers and the cash session only to manager/cashier, and
    expense categories only to manager (every key stays in the response).
  - **Y2:** a `rejected` key of the same organization may run again. The claim is an atomic
    `UPDATE … WHERE status = 'rejected'`; an accepted or `processing` key still answers
    `duplicate`.
  - **Y3:** an offline expense with `new_category` (and no `category_id`) uses the online
    `resolve_or_create_expense_category`.
- **2 endpoints** under `/api/v1`, inside `auth:sanctum` + `tenant` (P-046):

  | Method and path | Answer |
  |---|---|
  | `GET /sync/data` | `{ok, csrf, user{id,name,role}, snapshot, server_time}`, legacy JSON types (money as JSON numbers) |
  | `POST /sync/push` | `{ok, results[]}` for the first 50 actions; 400 bad JSON, 422 no actions, 401 guest, 419 CSRF, 403 suspended |

- **One transaction per item (P-047):** the legacy-shaped `sync_log` row first, then the B6–B8
  action (`CreateSale`, the B8 tab actions, `CreateExpense`) with the key "already claimed". A
  refused item is rolled back and recorded as `rejected` afterwards; an unexpected error answers
  a generic message and does not consume the key.
- **Parity with the real legacy `sync_process_batch` [V]:** 46 queued items (15 accepted,
  1 duplicate, 30 rejected), the resulting state of 17 tables, and the snapshot of each role
  before and after; legacy on PHP 8.2 = PHP 8.4.
- **Tests [V]:** Laravel 190 passed / 5 skipped (B9: 179 / 4; the new skip is the on-demand sync concurrency test); all legacy suites green.
- **No schema change, no index, no migration.** `sync_log` is used as it is (the B7/B8 pattern).

## 2. Files

### Legacy (separate commit, P-049)

| File | Change |
|---|---|
| `app/Services/sync_service.php` | `SYNC_ACTION_ROLES`, `sync_role_allows()`, snapshot per role, Y1 check in `sync_run_action`, Y2 reclaim, Y3 `new_category` |
| `tests/legacy_sync_fixes_test.php` (new) | 28 checks for Y1–Y3; refuses non-`_test` databases |

### Laravel (`platform/`), new

| File | Role |
|---|---|
| `app/Actions/Sync/ProcessSyncItem.php` | Validates one item (key format, type, role ability), claims the key, runs the action, records the result with the legacy messages |
| `app/Support/Sync/SyncSnapshot.php` | The `sync/data` snapshot (products limited to 1,000 as legacy, units, categories, customers, cash session, expense categories), blocks per role |
| `app/Support/Sync/SyncRejected.php` | Exception for a refused item |
| `app/Http/Controllers/Sync/SyncController.php` | The 2 endpoints, 50-item limit |
| `app/Http/Middleware/LegacyCsrfField.php` | On `POST api/v1/sync/push` without a token header, uses the body `_csrf` (what `offline.js` sends) as `X-CSRF-TOKEN` |

### Laravel, modified

- `app/Support/Sales/CheckoutInput.php`, `app/Support/Tables/SettleInput.php`: `clientId` may be
  `null`, meaning the caller already claimed the key (P-047).
- `app/Actions/Sales/CreateSale.php`, `app/Actions/Tables/SettleTab.php`: with a `null` key they
  neither create nor finish a `sync_log` row; the online behaviour is unchanged (B7/B8 tests green).
- `bootstrap/app.php`: `LegacyCsrfField` appended as global middleware (it only acts on the push
  route).
- `routes/api.php`: the 2 routes.

### Tests, new

| File | Tests |
|---|---|
| `tests/Feature/Sync/SyncFixtures.php` | Shared helpers (`push()`, `pushResult()`, `snapshot()`) |
| `SyncApiTest` | 5: an accepted item is recorded with its key and audit row and a repeat is `duplicate`; a refused item changes nothing, is recorded `rejected` and may run again; an unexpected error answers a generic rejection and keeps the key free; status codes and the 50-item limit; the snapshot keeps the legacy shape and number types |
| `SyncRolesTest` | 3: 4 roles × 6 types; snapshot blocks per role; guest 401, suspended 403, CSRF 419 |
| `SyncTenancyTest` | 1: another organization's products, customers, tabs and keys reveal nothing; snapshot of the session organization only |
| `SyncContractTest` | 1: the exact bodies `offline.js` builds (`enqueuePosSale`, `mapPayload`, `_csrf` in the body) |
| `SyncParityTest` | 1: §4 (191 assertions) |
| `SyncConcurrencyTest` | 1, on demand (`RUN_CONCURRENCY=1`); worker `tests/Concurrency/sync_worker.php` |
| `tests/parity/sync_snapshot.php` (repo root) | The shared fixture, the 46 items, resolvers and normalizers |
| `tests/legacy_sync_reference.php` (repo root) | Legacy side through `sync_process_batch`; refuses non-`_test` databases |
| `tests/reference/legacy_sync_fingerprint.json` | The parity target (P-051) |

### Docs

- This report, `DECISIONS.md` (D-041), `PROJECT_STATUS.md`.

## 3. Roles and security [V]

| Type | Ability | Owner | Manager | Cashier | Stock manager |
|---|---|---|---|---|---|
| `pos_sale` | `pos.sell` | ✓ | ✓ | ✓ | rejected |
| `table_draft_add`, `table_draft_update`, `table_serve`, `table_settle` | `tables.serve` | ✓ | ✓ | ✓ | rejected |
| `expense_create` | `expenses.manage` | ✓ | ✓ | rejected | rejected |

- A refused item answers `rejected` with the legacy text, runs no action and is recorded in
  `sync_log` (so a later retry after a role change can run again, Y2).
- The discount rule (`isManager`) follows `sales.discount`, as in B7.
- Snapshot blocks: customers `customers.manage`, cash session `cash.operate`, expense
  categories `expenses.manage`; the keys stay (empty list or `null`).
- Tenant: the organization comes only from the session membership; keys are claimed per
  organization; product, customer, tab and category ids from another organization get the
  actions' own "not available" messages (X7). Tested in `SyncTenancyTest`.

## 4. Parity [V]

- Fixture (both sides insert the same rows): Beer (bottle, crate of 12), Soda (low stock), an
  inactive product, customers (one inactive), expense categories, an open cash session, an area
  with two tables and two open tabs.
- 46 items cover every type accepted, every rejection rule (bank, credit, customer, no items,
  no session, bad key, bad type, bad date, foreign or unknown ids, stock, discounts), a duplicate,
  a rejected retry, `new_category`, and refusals for each role.
- Compared: each result (status and message, receipts and codes normalized), 17 tables after
  the run (sales, items, payments, stock, movements, cash, expenses, tabs, `sync_log`, audit;
  login/logout audit rows excluded), and the snapshot of each role before and after.
- Legacy result: 15 accepted, 1 duplicate, 30 rejected; PHP 8.2.12 and 8.4.28 fingerprints
  identical apart from the `php` field.

## 5. Differences and findings (for acceptance)

| # | Item | Note |
|---|---|---|
| **Z1** | The scenario lives in PHP (`sync_items()` in `tests/parity/sync_snapshot.php`), not in `tests/parity/sync_scenario.json` as the proposal named it | Placeholders (`{product:Beer}`, `{tab:1}`…) need code to resolve; one file holds fixture and items |
| **Z2** | An offline new expense category is created inside the expense transaction (B6 M6); legacy creates it before | Same final rows; a refused expense leaves no new category in Laravel |
| **S8** (new, client side) | `offline.js` `isOnlineOnlyForm` blocks offline tab payments and offline expenses, because those forms contain `data-online-only` fields | For the frontend phase; the server accepts both |
| **S9** (open) | The API rate limiter (60/min) may slow the sync of a large queue (one item per request) | Throttled items stay queued on the device and are retried; to be reviewed in B12 |
| – | The 1,000-product snapshot limit is kept (as legacy) | – |

## 6. Tests run [V] (2026-12-07)

**Laravel** (`umucyo_laravel_test`, PHP 8.4.28)

| Run | Result |
|---|---|
| Full suite | **190 passed, 5 skipped** (24,561 assertions, 551 s). Skipped: the on-demand concurrency tests and the benchmark |
| B10 tests | 11 passed, 1 skipped (the on-demand concurrency test), 560 assertions |
| Concurrency (`RUN_CONCURRENCY=1`) | passed: 4 processes pushing one key → 1 accepted, 3 duplicate; a rejected key retried by 4 processes at once → 1 accepted, 3 duplicate |
| Pint | applied to the B10 files, then clean |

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
| `tests/legacy_reports_fixes_test.php` | 30 / 30 |
| `tests/legacy_sync_fixes_test.php` | 28 / 28 |
| `tests/legacy_reports_dashboard_reference.php` | written; identical to the committed fingerprint apart from its timestamp (committed file restored) |
| `tests/legacy_sync_reference.php` | 46 items (15 / 1 / 30); PHP 8.4.28 identical apart from the `php` field |

**Not run:** browser tests of `offline.js` against Laravel (the client still uses the legacy URLs;
frontend phase).

## 7. Database and safety [V]

- No migration, schema change, index or MariaDB configuration change.
- Laravel ran only on `umucyo_laravel_test`; the legacy tests only on `umucyo_live1011_test`.
  `bar_management_db` was only read during the inspection (0 `sync_log` rows), so Y1–Y3 change
  no existing data.
- Ledgers stay append-only: sync calls the same B6–B8 actions (`CashLedger`, `StockLedger`).
- The six protected files are unchanged against `HEAD`.
- `tests/reference/legacy_report_fingerprint.json` keeps only its old line-ending change.

## 8. Git state

Uncommitted: the files of §2. `tests/reference/legacy_report_fingerprint.json` stays out of
commits.

## 9. Owner decisions

1. Accept B10, including Z1, Z2 and the findings S8 (frontend) and S9 (B12).
2. Then, on request: two commits, the legacy fixes Y1–Y3 first (`sync_service.php`,
   `legacy_sync_fixes_test.php`), then B10; push.
3. Then the B11 proposal (admin and platform).
