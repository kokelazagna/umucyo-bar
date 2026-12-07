# B10 – Offline sync API: design proposal

**Date:** 2026-12-07 · **Branch:** `phase-4-b1-laravel-foundation` @ `ba73d85` · **Status:** proposal,
**waiting for owner approval** (D-039). Nothing is built. No code, database, legacy or Git change
was made for this proposal.

Labels: **[V]** verified by a run or a query on 2026-12-07, **[R]** read from code (file:line),
**[P]** proposal.

## 1. What B10 is

- The Laravel version of the two legacy offline endpoints, `sync/data` (snapshot) and `sync/push`
  (queued actions), with the same contract as `public/assets/js/offline.js` expects
  (execution map, B10 card).
- It replays the six queued action types through the **B6/B7/B8 Laravel actions**, never through
  new business logic (W23 whitelist).
- Laravel stays non-user-facing: `offline.js` keeps calling the legacy URLs until the frontend
  phase switches them (D-019). B10 proves the Laravel side is ready and equal.

## 2. Legacy behaviour [R]

### 2.1 Endpoints (`app/Controllers/sync_controller.php`)

| Endpoint | Behaviour |
|---|---|
| `GET sync/data` | `{ok, csrf, user {id, name, role}, snapshot, server_time}` (:33-46) |
| `POST sync/push` | JSON body `{_csrf, actions: [...]}`; bad JSON 400 `bad_json`; CSRF 419 `csrf`; no actions 422 `no_actions`; else `{ok: true, results: [...]}` (:48-73) |

But `route.php` runs first (:58-91): a guest is **redirected** to the login page (302), an
inactive account too, and a bad CSRF token gets **403 HTML**. So the controller's own 401 and 419
answers are never reached [R].

### 2.2 Snapshot (`sync_service.php:32-92`)

- Active products that have at least one unit: id, code, name, brand, barcode, base unit,
  category, stock (int), units `{id, name, factor (int), price (float)}`.
- Active categories, active customers (`limit`, `debt` as floats, phone), expense categories,
  the open cash session `{id, opened_at, expected (float)}` or null, `server_time`.
- The same snapshot for **every role**. No password data.

### 2.3 Push (`sync_service.php:98-318`)

1. At most **50** actions per push; the rest are ignored silently (:101). `offline.js` sends
   **one** action per push (:500).
2. Per item:
   - the key `client_id` must match `^[A-Za-z0-9._-]{8,64}$`;
   - the type must be one of the six types;
   - otherwise the item is `rejected` with a fixed message.
3. **Key first:** a `sync_log` row with status `processing` is inserted **before** the action
   runs (:125). If the insert fails (global `UNIQUE uq_sync_client`), the answer is `duplicate`:
   "Already synced earlier (accepted|rejected). Nothing was done again." Or, for a row still
   processing or a key of another organization: "This action is already being processed or its
   result is unknown…" (:131-141).
4. The action runs through the online service function. On success the row becomes `accepted`
   with message and reference, an audit row `sync_<type>` is written, and the result carries
   `ref` (:143-156).
5. On **any** `Throwable` the row becomes `rejected` with `$e->getMessage()` (:157-165).

| Type | Online function | Offline rules (all re-checked by the online function) |
|---|---|---|
| `pos_sale` | `create_sale` | walk-in only, cash or Mobile Money only, at least one payment; message "Sale RCT… accepted (n RWF)" |
| `table_draft_add` | `add_draft_item` | – |
| `table_draft_update` | `update_draft_item` | quantity 0 removes the item |
| `table_serve` | `serve_draft_round` | – |
| `table_settle` | `settle_table_session` | walk-in only, cash or Mobile Money only; a non-manager keeps the stored discount (P-035 T3) |
| `expense_create` | `create_expense` | cash or Mobile Money only, category of the organization, valid date, amount > 0 |

- An offline sale is dated **when it is synced** (`sales.sale_date` takes its
  `CURRENT_TIMESTAMP` default at insert, `sale_model.php:90-93`). The device time
  is kept only in `sync_log.client_created_at`.
- It goes into the cash session that is **open at sync time**.

### 2.4 Client (`public/assets/js/offline.js`) [R]

- 401, 403 and 419 → "session expired" and the queue is kept (:502-509).
- `accepted` **and** `duplicate` → the item is removed from the queue (:515-519).
- `rejected` → kept in "needs attention", where the user can **retry** (same `client_id`,
  :206-212) or discard it.
- No `results` → up to 3 attempts, then needs attention (:512-514).
- The client does arithmetic on snapshot numbers: `cust.debt + credit` (`pos.js:324`) and
  `it.quantity * u.price` (:441). **Money in the snapshot must stay JSON numbers:** a string
  `debt` would be concatenated.

### 2.5 Data [V]

| Database | `sync_log` rows |
|---|---|
| `bar_management_db` (real, read only) | **0**: offline mode has never been used in production |
| `umucyo_live1011_test` | 66 test rows (`pos_sale` 22 accepted + 22 rejected, `expense_create` 22 accepted); 0 stuck in `processing` |

## 3. Findings

| # | Finding | Evidence | Proposal |
|---|---|---|---|
| **S1** | **No role check on sync.** Any logged-in role can push any action: a stock manager can record a sale or a table payment, a cashier can record an expense (online: expenses are manager only, `expense_controller.php:11`). The snapshot gives customers' debts and phones and the cash session to every role | [R] `sync_controller.php:16-31`, `sync_service.php:170-318`; no `require_role` | Fix in **both** apps (Q4) |
| **S2** | **Retrying a rejected item loses it.** The retry resends the same key; the server answers `duplicate` ("Already synced earlier (rejected)"); the client treats `duplicate` as done and **deletes** the item with "Already synced earlier - no duplicate was created." A sale rejected for "no open cash session" and retried after opening one is silently lost | [R] `sync_service.php:131-137`, `offline.js:206-212, 515-519` | Fix in **both** apps (Q4): a rejected key may run again |
| **S3** | **Offline "Other / New category" expense is always rejected.** The form sends `new_category`; the server ignores it and answers "The expense category no longer exists on the server." Online, the same field creates the category (B6 P-025) | [R] `offline.js:367-371`, `sync_service.php:294-298`, `expense_controller.php:64` | Fix in **both** apps (Q4), using the existing online rule |
| S4 | Any `Throwable` message goes to the client and to `sync_log`, including database error text; such a key is then consumed (a later retry is `duplicate`) | [R] `sync_service.php:157-165` | Laravel: generic message, key not consumed (X3). Legacy: kept (no row ever, §2.5) |
| S5 | Key and action are not atomic: a crash between them leaves a `processing` row; its retries get "result is unknown" | [R] :125-153; [V] 0 such rows | Laravel: one transaction (X1). Legacy: kept |
| S6 | A guest or expired session gets a 302 to the login page, not 401; the client then fails on `r.json()` and only stops syncing (no "sign in again" notice) | [R] `route.php:58-66`, `offline.js:530-535` | Laravel answers 401/419 JSON (the client's expected codes). Legacy: kept |
| S7 | More than 50 actions: the rest are dropped without a result | [R] :101 | Kept in both (the client sends one); Laravel returns a result only for the first 50, as legacy |

## 4. Proposed Laravel API [P]

| Method and path | Access |
|---|---|
| `GET /api/v1/sync/data` | `auth:sanctum` + `tenant`; the snapshot blocks per role (Q3) |
| `POST /api/v1/sync/push` | `auth:sanctum` + `tenant` + CSRF; each item checked against its online ability (Q4) |

**Contract:** the legacy JSON, field for field:
- `sync/data`: `{ok, csrf, user, snapshot, server_time}`, with `csrf` = the Laravel session
  CSRF token.
- `sync/push`: body `{_csrf, actions}`; `_csrf` is accepted as the CSRF token (it is copied to
  `_token` by a small route middleware), and the `X-CSRF-TOKEN` / `X-XSRF-TOKEN` headers also
  work. Answers: 400 `bad_json`, 401 (guest), 419 (CSRF), 422 `no_actions`, 403 (suspended
  member, as every endpoint), else `{ok: true, results}`.
- Result items: `{status: accepted|rejected|duplicate, client_id, message, ref?}`, with the
  legacy message texts.
- **Snapshot numbers keep the legacy JSON types** (ids, stock and factors as integers; prices,
  limits, debts and `expected` as JSON numbers rounded to 2 decimals). This is the one place where
  B10 does **not** use exact decimal strings (V1 of B9), because the client does arithmetic on
  them (§2.4).

**Files**
- `app/Http/Controllers/Sync/SyncController.php` (`data`, `push`);
- `app/Actions/Sync/ProcessSyncItem.php` (one item, one transaction), `ProcessSyncBatch.php`;
- `app/Support/Sync/SyncSnapshot.php`, `SyncKey.php` (the legacy-shaped `sync_log` row);
- `app/Http/Middleware/LegacyCsrfField.php` (`_csrf` → `_token`, sync push only);
- small change to the reused actions: an optional **key claimer** (§5).

## 5. Idempotency and transactions [P]

**Today in Laravel:** B7 checkout and B8 settle and draft-add claim their own key
(`action_type` `pos_checkout`, `table_settle_online`, `table_draft_add_online`) as the first
statement of their transaction (P-027, P-033).

**B10:** `ProcessSyncItem` runs **one transaction per item**:
1. It inserts the legacy-shaped `sync_log` row first: `action_type` = the item type, `payload` = the
   item JSON, `client_created_at` from `created_at`, `status` `accepted`.
2. It calls the B6/B7/B8 action **inside the same transaction**. The action receives a key
   claimer that says "already claimed", so it does not insert a second key. The online endpoints
   keep their own claim unchanged.
3. It writes the message, the reference and the `sync_<type>` audit row, then commits.

Outcomes:

| Case | Result | `sync_log` |
|---|---|---|
| Accepted | `accepted`, legacy message, `ref` | one `accepted` row, written with the action (atomic) |
| Business rule refused | `rejected`, the action's message | transaction rolled back, then one `rejected` row inserted on its own (as legacy, so the key's history is kept) |
| Key already `accepted` | `duplicate`, "Already synced earlier (accepted). Nothing was done again." | unchanged |
| Key already `rejected` | **with Q4 fix:** the row is locked (`FOR UPDATE`) and the action runs again; on success the row becomes `accepted`. **Without the fix:** `duplicate`, as legacy | updated |
| Key of another organization | `duplicate`, the legacy "already being processed or its result is unknown" text; nothing is revealed | unchanged |
| Unexpected error (database, bug) | `rejected`, "The server could not process this action. Retry it later." The key is **not** recorded, so a retry runs it again. Logged server side | none |
| Two pushes of the same key at once | one runs; the other gets `duplicate` (UNIQUE key) | one row |

**Lock order:** key → the action's own order (P-027/P-033: tables and sessions → sale → products
ascending → customer → cash session last). Unchanged.

## 6. Roles (Q3, Q4) [P]

| Action | Ability (same as online) | Roles |
|---|---|---|
| `pos_sale` | `pos.sell` | manager, cashier |
| `table_draft_add`, `table_draft_update`, `table_serve`, `table_settle` | `tables.serve` | manager, cashier |
| `expense_create` | `expenses.manage` | manager |
| any | owner passes every check | owner |

- A refused item answers `rejected`, "You do not have permission for this action." and is recorded
  as rejected. It is not an HTTP 403, so the rest of the batch still runs and the client shows the
  reason.
- **Snapshot per role:**

  | Block | Roles |
  |---|---|
  | products, categories | every member |
  | customers | `customers.manage` (manager, cashier) |
  | cash session | `cash.operate` (manager, cashier) |
  | expense categories | `expenses.manage` (manager) |

  Every key stays in the response (empty list or `null`), so the contract does not change.

## 7. Deliberate differences (Laravel only) [P]

| # | Difference | Why |
|---|---|---|
| X1 | Key and action in one transaction; no `processing` row is ever left | S5 |
| X2 | Exact decimals inside; snapshot numbers keep the legacy JSON types | §4 |
| X3 | Unexpected errors: a generic message, the key is not consumed | S4 |
| X4 | Guest 401 JSON, CSRF 419 JSON (the codes the client already handles) | S6 |
| X5 | The Laravel CSRF token; `_csrf` in the body accepted | Sanctum session (D-020) |
| X6 | Role rules per action and per snapshot block | S1 (also fixed in legacy if Q4 = yes) |
| X7 | Foreign or unknown ids in a payload: the action's own messages (B7/B8 already return the legacy texts for body ids) | – |

**Kept from legacy (not changed):** sale dated at sync time and booked in the session open at
sync time; walk-in, cash and Mobile Money only offline; the 50-item limit; the message texts; the
audit rows; duplicates detected by key only (no request hash, unlike the online P-027 keys,
because the queue resends the same item).

## 8. Legacy fixes (Q4) [P]

A separate small task and commit **before** the B10 code, as for F1 and T1–T7, with a regression
test `tests/legacy_sync_fixes_test.php`. Only `app/Services/sync_service.php` and
`app/Controllers/sync_controller.php` change; no protected file.

| Fix | Change |
|---|---|
| **Y1** (S1) | Before running an item: `pos_sale` needs manager or cashier, the table actions manager or cashier, `expense_create` manager; owner always. Otherwise `rejected`, "You do not have permission for this action." The snapshot blocks per role as §6 |
| **Y2** (S2) | Key claim: if the insert fails and the existing row of this organization is `rejected`, `UPDATE sync_log SET status = 'processing' … WHERE … AND status = 'rejected'`; one affected row → run the action again; zero → `duplicate` as now (concurrency-safe) |
| **Y3** (S3) | `expense_create` with `new_category` (and no `category_id`) uses `resolve_or_create_expense_category`, as the online form does |

The real database has 0 `sync_log` rows (§2.5), so none of these fixes changes existing data.

## 9. Parity and tests [P]

**Parity:** `tests/legacy_sync_reference.php` (new) replays a scenario of about 35 queued items
through the real `sync_process_batch` on PHP 8.2, on `umucyo_live1011_test`. The scenario covers:
- every type accepted;
- every rejection rule (bank, credit, customer, no items, no session, bad key, bad type, bad
  date, foreign category);
- a duplicate, a rejected retry, `new_category`, and role refusals (after Y1–Y3).

`SyncParityTest` replays the same items through `/api/v1/sync/push` and compares the results and
the resulting state (sales, items, payments, stock, cash, expenses, `sync_log`, audit). Files:
`tests/parity/sync_scenario.json`, `tests/parity/sync_snapshot.php`,
`tests/reference/legacy_sync_fingerprint.json`, plus a snapshot (`sync/data`) comparison per role.

**Laravel tests**

| Test | Covers |
|---|---|
| `SyncApiTest` | contract shapes and status codes, 50-item limit, snapshot JSON types, `client_created_at`, unexpected error not consuming the key |
| `SyncRolesTest` | 4 roles × 6 types; snapshot blocks per role; guests 401, suspended 403, CSRF 419 |
| `SyncTenancyTest` | another organization's ids and keys reveal nothing; snapshot of the session organization only |
| `SyncContractTest` | the exact JSON `offline.js` builds (`enqueuePosSale`, `mapPayload`) is accepted |
| `SyncConcurrencyTest` | on demand (`RUN_CONCURRENCY=1`): the same key pushed twice at once runs once |
| `SyncParityTest` | §9 |

**Not in B10:** a browser test of `offline.js` against Laravel. The client still uses the legacy
URLs, so this belongs to the frontend phase.

## 10. Database

No schema change, no index, no migration. `sync_log` is used as it is (the B7/B8 pattern).

## 11. Questions for the owner

| # | Question | Recommendation |
|---|---|---|
| Q1 | Approve the 2 endpoints, the contract of §4 (legacy JSON, `_csrf` accepted, snapshot numbers as JSON numbers) and the files | Yes |
| Q2 | Approve the transaction design of §5 (one transaction per item, rejected recorded after rollback, unexpected errors not consuming the key) | Yes |
| Q3 | Snapshot blocks per role (§6) | Yes |
| Q4 | Legacy fixes Y1 (roles), Y2 (retry of a rejected item) and Y3 (offline new expense category) in both apps, as a separate task and commit before B10 | Yes, all three |
| Q5 | Approve the deliberate differences X1–X7 and the kept behaviour of §7 (offline sales dated and booked at sync time) | Yes |
| Q6 | Parity and tests of §9, new fingerprint file `legacy_sync_fingerprint.json` | Yes |

## 12. After B10

- **B11 (admin and platform):** users and invitations, audit viewer, organization settings,
  per-organization export, SUPER_ADMIN operations; closes C5. A proposal comes after B10 is
  accepted; a possible additive invitations table needs its own schema approval and backup.
- **B12 (backend acceptance):** OpenAPI documentation, security review, full parity run; then the
  owner accepts the backend before any frontend work (D-019).
