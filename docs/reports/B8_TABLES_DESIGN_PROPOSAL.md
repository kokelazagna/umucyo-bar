# B8 Tables – legacy inspection and design proposal

**Date:** 2026-12-04. **Branch:** `phase-4-b1-laravel-foundation` (pushed to `7aec28f`, D-030).
**Status:** proposal only. **No B8 code is written.** Implementation needs the owner's
approval of §9.

Labels: **[V]** verified by running the real legacy code on the test copy;
**[R]** read in the code, not run; **[P]** proposal.

---

## 0. State check [V]

- B2–B7 and the legacy fixes P-019, P-025, P-031 and F7 are committed and pushed
  (`1766408..7aec28f`, D-030).
- The working tree holds only:
  - the status-document updates for the push;
  - this proposal;
  - `tests/reference/legacy_report_fingerprint.json`, which differs only in line endings
    and stays out of commits.
- The six protected files are unchanged. The real database was not touched: every
  query in this inspection ran on `umucyo_live1011_test` or `umucyo_laravel_test`.
- **Test residue:** the probe in §1.7 added throwaway rows to `umucyo_live1011_test`,
  organization 1, tagged `B8P…` (areas, tables, a product, tabs). They stay, like the
  earlier parity organizations.

## 1. Legacy tables code: what it really does

### 1.1 Files and routes [R]

| Piece | File |
|---|---|
| Floor, tabs, rounds, serve, void, settle, transfer, merge, close | `app/Controllers/table_controller.php` (module `table`) |
| Rules (one transaction per workflow) | `app/Services/table_service.php` (689 lines) |
| Queries | `app/Models/table_model.php` |
| Area and table administration | `app/Controllers/settings_controller.php` (`areaStore`, `areaUpdate`, `tableStore`, `tableUpdate`), `app/validators/settings_validator.php` |
| Offline replay (B10, for contract only) | `app/Services/sync_service.php:224-286` (`table_draft_add`, `table_draft_update`, `table_serve`, `table_settle`) |

**Roles:**
- `table/*`: manager and cashier (`table_controller.php:42`); the owner always passes.
- `void`, `transfer`, `merge`: manager only (`:61-69`).
- `settings/*`: manager only (`settings_controller.php:13`).
- A stock manager gets 403 everywhere.
- Laravel already has these abilities: `tables.serve`, `tables.manage`, `settings.manage`.

**Double submits:** every form carries a one-time token per action
(`table_tokens[action]`, `table_controller.php:19-39`). A reused token answers "That form
was already submitted…".

### 1.2 Tables and data model [V]

- `bar_areas`: has `organization_id`; unique per organization **and** a global unique
  `uq_area_name`.
- `bar_tables`: **no** `organization_id`; it is scoped through `area_id`. It has a global
  unique `uq_table_code` plus `uq_bar_tables_area_code`. Status is one of `available`,
  `occupied`, `reserved`, `out_of_service`.
- `table_sessions`: has `organization_id`; status `open`/`closed`; index
  `(table_id, status)`.
- `orders`: has `organization_id`; state `draft`/`served`/`closed`; channel `TABLE`.
- `order_items`: has `organization_id`; holds price, factor and cost snapshots; state
  `draft`/`served`/`void`. **Draft lines are hard-deleted** when removed. They are not
  financial records.
- **The tab is an open sale:** `sales.status = 'open'` with `table_session_id` set.
  - `sale_items.order_item_id` links each billed line to its served draft line.
  - `line_status` is `active` or `void`.
- Laravel models exist for all of them (B2). `Sale`, `SaleItem` and `Payment` refuse
  deletion; `OrderItem` allows it (drafts).

### 1.3 Workflows and checks, in order (the first failure wins) [R]

**Open** (`open_table_session`, `:30`)
1. The table is not found or not active → "Table not found or not active."
2. The table is out of service → "Table T is out of service."
3. The table already has an open session (`FOR UPDATE` on `table_sessions`) → "…already
   has an open session (session #N)."
4. The waiter, if one is given, is not an active user of the organization → "Choose an
   active waiter."
5. **Writes:**
   - the session;
   - table status `occupied`;
   - audit `table_session_open`.

**Add a draft line** (`add_draft_item`, `:117`)
1. The quantity must be 1–100000.
2. The session must be open (locked).
3. The product must be active.
4. The unit must belong to the product.
5. The price must be > 0.
6. **Writes:**
   - the draft order is reused or created;
   - the line, with factor, price and `avg_cost` snapshots.
   - **No stock movement and no audit.**

**Update or remove a draft line** (`:161`)
- The line must belong to the session and be `draft` in a `draft` order.
- A quantity of 0 **deletes** the line. Above 100000 is refused.

**Clear the draft round** (`:189`): deletes every draft line.

**Serve** (`serve_draft_round`, `:213`), retried 3 times on a duplicate receipt number:
1. The session must be open (locked).
2. There must be draft lines, locked in `product_id, id` order.
3. The open sale is locked, or created with the next `REC-` number.
4. Per line:
   - the product is locked and must be active;
   - stock must cover the line;
   - **stock deducted once**, with a `sale_items` line at the frozen `avg_cost`;
   - stock movement `sale`, "Served at table T (round #N)";
   - the draft line is marked `served`.
5. The order is closed, the running totals are added, and audit `table_serve` is written.
6. A repeat finds nothing left: "There are no unserved draft items to serve."

**Void a served line** (manager; `void_served_item`, `:308`)
1. The reason must be at least 3 characters.
2. There must be an open sale (locked).
3. The line must be active on that sale.
4. **Writes:**
   - the line becomes `void`, and the draft line `void`;
   - stock is returned: movement `sale_cancel` at the frozen cost;
   - totals are recomputed as subtotal − stored discount;
   - audit `table_item_void`.

**Settle** (`settle_table_session`, `:370`): partial, split, or credit for the remainder.
1. The session must be open.
2. There must be an open sale.
3. The sale must have at least one active line.
4. Discount > subtotal → refused.
5. The already-paid amount must not exceed the new total.
6. Per payment:
   - the amount must be > 0;
   - the method must be valid;
   - mobile money and bank need a reference.
7. **Credit:** only when a customer is chosen; it covers the whole remaining balance and
   uses the same limit and override rules as POS.
8. At least one payment or some credit is required.
9. A cash payment needs an open cash session (not locked).
10. **Writes:**
    - payments, with cash `sale`/in;
    - the sale's totals;
    - debt and `current_debt`;
    - audits `credit_limit_override` and `discount`.
11. If the bill is fully covered:
    - it is refused if draft lines remain;
    - otherwise the sale is `completed` (`cash_session_id` only when this settlement has
      cash), the session `closed`, the drafts `closed`, the table `available`;
    - audit `table_settle`.
12. Otherwise: audit `table_partial_payment`.

**Settle, controller side** (`table_controller.php:277`)
- A non-manager's discount is **forced to 0** (no message).
- An "Other" customer is created **before** the settlement transaction.

**Transfer** (manager; `:575`)
1. The reason must be at least 3 characters.
2. The session must be open.
3. The target table must be found, active, different, not out of service, and without an
   open session.
4. **Writes:**
   - the session moves;
   - source `available`, target `occupied`;
   - audit `table_transfer`.

**Merge** (manager; `:624`; the target is the URL session, the source is in the body)
1. The reason must be at least 3 characters.
2. Both sessions must be open and different.
3. The orders move to the target.
4. If only the source has a bill, the bill moves.
5. If both have a bill:
   - the lines and payments move to the target;
   - the target's totals are recomputed with **the target's** discount;
   - the source sale is marked `cancelled` "Merged into receipt …".
6. The source session is closed, its table `available`, and audit `table_merge`.

**Close an empty tab** (`:73`)
1. The session must be open.
2. It must have no served lines and no open sale.
3. **Writes:**
   - the session closed "Closed with nothing served";
   - table `available`;
   - audit `table_session_close`.

**Areas and tables** (settings, manager)
- An area name must be 2–80 characters.
- A table code is upper-cased and 1–20 characters; it needs an area; capacity 1–100;
  floor position up to 40 characters.
- The area must belong to the organization.
- A duplicate → "That … already exists."
- Audits: `area_create`, `area_update`, `table_create`, `table_update`.

### 1.4 Lock order today [R]

| Workflow | Order |
|---|---|
| Serve | session → draft lines → open sale → products (ascending `product_id`) |
| Settle | session → sale → customer; the cash session is **not** locked |
| Merge | source session → target session (caller order) → both sales |

- **Open** locks `table_sessions` rows `FOR UPDATE`, **not the table row**. The file
  header says otherwise (`:13-14`).
- **Transfer** does not lock the target table.

### 1.5 Data already affected [V]

Counted on the test copy, real-data rows only (before 2026-12-04):

| What | Count |
|---|---|
| Open tabs with no active line | 0 |
| Open tabs where paid > total | 0 |
| Completed table sales that were overpaid | 0 |
| Negative discounts | 0 |
| Closed sessions with draft orders | 0 |
| Open table sessions | 152 |
| Areas / tables | 162 / 184 |

- The 152 open sessions are mostly test residue, as the execution map warns (D-011:
  classify, never delete).
- The findings below have **not** hit the copied data yet.

### 1.6 Receipt numbers [R]

- `next_receipt_number` runs at the first serve.
- The sale keeps that `sale_date`, so a completed table sale is dated at its first round,
  not at its settlement.
- B7 `ReceiptNumbers::next()` reproduces it.

### 1.7 Legacy findings (new; confirmed by running the real service code) [V]

Probe: `b8_probe.php` in the session scratchpad, run on PHP 8.2 against
`umucyo_live1011_test`. The results:

| # | Finding | Evidence |
|---|---|---|
| **T1** | **A negative settlement discount is accepted.** CLAUDE.md §9 says a discount is never negative. POS refuses one ("Discount cannot be negative."). | Discount −500 on a 1,000 bill: total stored **1,500**, discount **−500.00** |
| **T2** | **Overpayment is accepted.** POS refuses one ("Payments (…) are more than the total (…)"). The drawer records the full cash amount, so the expected cash is too high. | 5,000 cash on a 1,000 bill: sale completed with `amount_paid` **5,000**, cash in **5,000** |
| **T3** | **A later settlement by a cashier erases a manager's discount.** The controller sends 0 for non-managers, and the service stores it. | Manager: discount 200, total 1,800. Cashier pays 100: discount **0**, total **2,000** |
| **T4** | **A void after a partial payment can push the total below what was paid, and the tab is then stuck.** Every settle answers "The discount would make the total…", and close refuses because a bill exists. | Paid 1,500 of 2,000, voided 1,000: total 1,000 < paid 1,500. Settle and close both refused |
| **T5** | **A tab whose lines are all voided can never be closed.** Settle says "no active served items", and close says "already has … a bill". Even the B7 cancel message points to "close the table session", which is impossible. | Session stays `open` after both attempts |
| **T6** | **Closing an "empty" tab leaves its draft round behind.** The draft order stays `draft` on a closed session. | Order state `draft`, 1 item, session closed |
| **T7** | **Merging two bills drops the source discount.** The target is recomputed with its own discount only. The source cash transaction keeps pointing at the cancelled source sale. | Source discount 300 lost: target total 3,000 = 2,000 + 1,000 |
| **T8** | **Area names and table codes are unique across all organizations** (`uq_area_name`, `uq_table_code`). Another organization's name is refused as "already exists", which leaks that it exists. | Creating another organization's area name and table code both fail |
| T9 | A `reserved` table can be opened. The app never sets `reserved` itself. | Open succeeded |
| T10 [R] | Saving another organization's table or area id changes nothing (the update is joined on the organization), but still writes an audit row and says "saved". | Read only |
| T11 [R] | The settlement's "Other" customer is created outside the settlement transaction: it stays even when the settlement is refused (as in B7 S6). | Read only |
| T12 [R] | `cash_session_id` is set on completion only when the **final** settlement has cash. An earlier cash part leaves it NULL. | Read only (B9 report impact) |
| T13 [R] | Opening the same table at the same instant relies on gap locks: an expected deadlock rolls one back. The table row is never locked. **Assumed**; to be measured by the B8 concurrency test. | Not measured |

## 2. Laravel building blocks to reuse [V]

- **Models:** `BarArea`, `BarTable`, `TableSession`, `Order`, `OrderItem`, `Sale`,
  `SaleItem`, `Payment`, with tenant scoping. `BarTable` and its tenancy go through the
  area.
- **Shared services:**
  - `StockLedger::lock/move`: the only stock writer;
  - `CashLedger::lockOpenSession/record`: the only cash writer;
  - `ReceiptNumbers::next()`;
  - `Money` (bcmath);
  - `AuditLogger`;
  - `LegacyCodes` (customer codes).
- **From B7:**
  - the `client_id` idempotency on `sync_log` (P-027);
  - the credit-limit and "Other customer" logic of `CreateSale`;
  - `CancelSale` already reopens a cancelled table bill's session (P-030).
- **Abilities:** `tables.serve` (manager, cashier), `tables.manage` (manager),
  `settings.manage` (manager), `sales.discount` (manager), `sales.view_cost` (manager).
- **Parity harness:** `tests/parity/legacy_action_runner.php` (whitelisted session keys)
  and the B5–B7 snapshot helpers.

## 3. Proposed endpoints [P]

| Method and path | Ability | Legacy |
|---|---|---|
| `GET /api/v1/areas` | `tables.serve` | `get_all_areas` |
| `POST /api/v1/areas` | `settings.manage` | `settings/areaStore` |
| `PATCH /api/v1/areas/{area}` | `settings.manage` | `settings/areaUpdate` |
| `GET /api/v1/tables` (the floor: table, area, open session, bill, waiter, draft count) | `tables.serve` | `get_floor_tables` |
| `POST /api/v1/tables` | `settings.manage` | `settings/tableStore` |
| `PATCH /api/v1/tables/{table}` | `settings.manage` | `settings/tableUpdate` |
| `GET /api/v1/table-sessions` (open tabs with balance and minutes open) | `tables.serve` | `get_open_tabs` |
| `GET /api/v1/table-sessions/{session}` (drafts, billed lines, payments, rounds) | `tables.serve` | `get_session_view` |
| `POST /api/v1/table-sessions` (`table_id`, `waiter_id`) | `tables.serve` | `open` |
| `POST /api/v1/table-sessions/{session}/items` | `tables.serve` | `addItem` |
| `PATCH /api/v1/table-sessions/{session}/items/{item}` (0 removes) | `tables.serve` | `updateItem` |
| `DELETE /api/v1/table-sessions/{session}/items/{item}` | `tables.serve` | `removeItem` |
| `DELETE /api/v1/table-sessions/{session}/items` | `tables.serve` | `clearDraft` |
| `POST /api/v1/table-sessions/{session}/serve` | `tables.serve` | `serve` |
| `POST /api/v1/table-sessions/{session}/settle` (`client_id`, payments, discount, customer, override) | `tables.serve` | `settle` |
| `POST /api/v1/table-sessions/{session}/close` | `tables.serve` | `close` |
| `POST /api/v1/table-sessions/{session}/void` (`sale_item_id`, reason) | `tables.manage` | `void` |
| `POST /api/v1/table-sessions/{session}/transfer` (`target_table_id`, reason) | `tables.manage` | `transfer` |
| `POST /api/v1/table-sessions/{session}/merge` (`source_session_id`, reason; the URL session is the target) | `tables.manage` | `merge` |

**Rules for every endpoint:**
- Roles are checked before validation.
- Foreign route ids → 404. Foreign ids in the body keep the legacy 422 messages.
- Legacy messages word for word.
- One transaction per workflow.
- Cost columns (`unit_cost`, `cost_total`, `unit_cost_snapshot`) are hidden from
  cashiers, as in P-030.

**Planned files:**
- Actions in `app/Actions/Tables/`: `OpenTab`, `AddDraftItem`, `UpdateDraftItem`,
  `ClearDraft`, `ServeRound`, `VoidServedItem`, `SettleTab`, `TransferTab`, `MergeTabs`,
  `CloseEmptyTab`.
- Area and table administration in `app/Actions/Floor/`.
- Controllers, requests and policies, following the B4–B7 pattern.

## 4. Idempotency and concurrency [P]

**Idempotency**
- **Settle** moves money, so it takes a required `client_id`. It works exactly like
  P-027:
  - a `sync_log` row with action `table_settle_online` (payload hash), written first in
    the transaction;
  - a repeat answers 409 with the sale;
  - the same key with different input answers 409;
  - a refused settlement frees the key.
- **Serve** is naturally idempotent (a repeat finds no draft lines).
- **Open, close, void, transfer and merge** fail safely on a repeat, because their state
  checks refuse it.
- **Draft add:** a repeat only adds a visible, removable line, with no stock or money
  effect. I propose an **optional** `client_id`, which B10 will need for the offline
  `table_draft_add`.

**Lock order** (one order everywhere, so there are no deadlocks)
1. Table rows, ascending id (open, transfer).
2. Session rows, ascending id (merge locks both).
3. The open sale(s).
4. Products, ascending id.
5. The customer.
6. **The cash session, last**, re-checked inside the transaction (as B7 S4).

**Concurrency tests (real processes, as in B7)**
- Two opens of one table → exactly one session.
- Two serves → stock deducted once.
- Two settlements with one key → one payment.
- A→B and B→A merges at the same time → one merge, no deadlock.
- Void and settle at the same time → consistent totals.
- One negative control, like B7's.

## 5. Proposed deliberate differences (technical, no business change) [P]

| # | Difference | Why |
|---|---|---|
| U1 | `client_id` idempotency on settle (and optional on draft add) | Replaces the per-form session tokens, as P-027 did for POS |
| U2 | Table row locked on open and transfer; both sessions locked in ascending id order on merge | Removes the T13 race and a merge deadlock |
| U3 | Cash session locked last and re-checked | As B7 S4 |
| U4 | "Other" customer created inside the settle transaction (fixes T11) | As B7 S6 |
| U5 | Exact decimals (bcmath) | As B7 S7 |
| U6 | Foreign route ids → 404; another organization's table or area id on update → 404 with no audit (fixes T10) | As B7 S8 |
| U7 | The session detail returns lines, payments and rounds in one response | The API replaces the server-rendered page |

## 6. Business findings: owner decisions [P]

**These change behaviour**, so they need the owner (CLAUDE.md §9, "never silently
change a business rule").

**Recommendation:** fix each one **in legacy too**, as a separate small legacy commit
before B8, like P-019 and P-031. The parity test then compares fixed against fixed, and
legacy stays the correct fallback. If a fix is declined, Laravel keeps the legacy
behaviour.

| # | Recommended fix | Message (legacy wording where one exists) |
|---|---|---|
| T1 | Refuse a negative settlement discount | "Discount cannot be negative." (POS) |
| T2 | Refuse an overpayment at settlement (amount paid before + now > total) | "Payments (X RWF) are more than the total (Y RWF)." (POS) |
| T3 | A settlement by a non-manager keeps the stored discount; only a manager can change it | none (no new message) |
| T4 | Refuse a void that would make the total lower than what was already paid | New: "This bill has already received X RWF. Voiding this line would make the total lower than that." |
| T5 | Allow "close" when the open bill has no active line and no payment. The empty sale is marked `cancelled` ("Closed with every line voided"), the session is closed and the table freed. Nothing is deleted. | none |
| T6 | Closing an empty tab also closes its draft round (`orders.state = 'closed'`, as settlement already does) | none |
| T7 | Merging two bills keeps both discounts: target discount = target + source discount, audited in the merge text | none |
| T8 | **Not in B8.** Retiring the global uniques `uq_area_name` and `uq_table_code` is a schema change (migration 004, already planned for other global uniques); it needs its own approval and backup. B8 keeps the legacy message and documents the leak in a test. | – |
| T9 | Keep (`reserved` is informational) | – |
| T12 | Keep for now; to be reviewed in B9 (reports) | – |

## 7. Parity scenario [P]

`tests/parity/tables_scenario.json` (about 60 steps) is replayed through the real
legacy controllers on PHP 8.2 and through `/api/v1`, then compared step by step and in
the end state.

**The runner:** `legacy_action_runner.php` gets one more whitelisted session key,
`table_tokens`.

**Setup**
- An area; tables T1–T6 (T6 out of service).
- Products Beer (crate 24) and Soda (inactive).
- Stock bought through a purchase.
- Customers Alice (limit 10,000), Bob (limit 0) and Carol (inactive).
- A cash session.

**Steps**
- Open: refusals (inactive, out of service, already open, foreign waiter).
- Drafts: add, update, remove, clear, with every quantity, product and unit refusal.
- Serve: twice, plus "nothing to serve", "not enough stock" and a product made inactive.
- Void: no reason, a foreign line, success.
- Settle:
  - partial cash, mobile money without a reference;
  - a cashier discount;
  - credit (over the limit, with an override, by a cashier);
  - "Other" customer;
  - drafts left before closing;
  - full settlement.
- Transfer: same table, occupied target, success.
- Merge: two bills, a bill with no bill.
- Close an empty tab, and close refused with a bill.
- Every role, plus a stock manager (403).
- Regression steps for each approved T fix.

**End-state snapshot:**
- `bar_areas`, `bar_tables`;
- `table_sessions`, `orders`, `order_items`;
- `sales`, `sale_items`, `payments`;
- `stock_movements`, `products`;
- `cash_transactions`;
- `customers`, `customer_debts`;
- `audit_logs`.

Ordinals and receipt numbers are normalized as in B7.

## 8. Test plan [P]

| Test | Covers |
|---|---|
| `TablesApiTest` | Each endpoint, success and refusal, response shape |
| `TablesRolesTest` | 4 roles × every endpoint (403 before validation), cost columns hidden from cashiers, guests 401 |
| `TablesTenancyTest` | Another organization's session, table, area, draft line, sale line, customer and waiter: 404 or the legacy 422, nothing written; an `organization_id` in the body is ignored; another organization's `client_id` → 409 with nothing revealed |
| `TablesParityTest` | §7 against `legacy_tables_fingerprint.json` (PHP 8.2 = 8.4 checked) |
| `TablesConcurrencyTest` | §4, real processes, run on demand (`RUN_CONCURRENCY=1`) |
| `tests/acceptance.php` (legacy, 31 checks) | Stays green; its table scenarios are covered again by the parity scenario |
| `tests/cross_tenant_test.php` | New checks only if a legacy fix touches a tenant query |

## 9. Owner decisions

| # | Question | Recommendation |
|---|---|---|
| Q1 | Approve the endpoints (§3) and the file layout | Yes |
| Q2 | Approve the idempotency and lock design (§4): `client_id` required on settle, optional on draft add | Yes |
| Q3 | Approve the technical differences U1–U7 (§5) | Yes |
| Q4 | For each of T1–T7: fix in **both** apps (separate legacy commit first), fix in Laravel only, or keep legacy behaviour | Fix T1–T7 in both apps |
| Q5 | T8 (the global uniques): leave for migration 004, with its own approval and backup | Yes, not in B8 |
| Q6 | Cost columns hidden from cashiers on tab responses (as P-030) | Yes |

**Not requested here:** commits, push, merge, PR, deployment, frontend, any schema
change, offline sync (B10), reports (B9).

## 10. Next step

After approval:
1. The approved legacy fixes, in a separate commit (only on the owner's request).
2. The legacy parity reference on PHP 8.2.
3. The B8 actions, endpoints and tests on the copies only.
4. The B8 report.

Then stop for owner acceptance.
