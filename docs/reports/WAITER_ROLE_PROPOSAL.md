# Waiter role – proposal (2026-12-13)

Status: **built 2026-12-14 on the copies (D-102); accepted 2026-12-14 (D-103); not committed.** What was built and tested: §6.

**Owner decisions (2026-12-13):** Q1 (a) the waiter's Send order serves the round at once; Q2 (b) **new app only** (no legacy change; waiters start when the tables module is switched to the new app); Q3 (a) all tables.

**Owner requirements added later the same day** (said in the F6 review session, passed on to this proposal):
- "waiter must see products and selling price and all information needed" – approved ("yes that requirement is good"). See §2a.
- "waiter need know how many order press and their status and how much money sales" – see §2b. On the money figure the owner answered "this is ok" to "the value of the orders the waiter sent, or the money actually paid on their tabs; period today, their shift, or a date range". The exact reading is still to be confirmed (§4, Q4–Q5).

**Owner decisions on the open questions (2026-12-13):** Q4 (a) show both figures; Q5 (a) today by default plus a date range, no separate shift; Q6 the read-only endpoint `GET tables/my-orders` is **approved**.

Owner request (chat, 2026-12-13): "add role called 'Waiter' the one who order products
(beer, juice, ...) of client/customer and must be way of having screen of all products and press order".

## 1. What exists today [V]

| Fact | Where |
|---|---|
| Four roles in the shared `roles` table (owner, manager, cashier, stock_manager). The table is global (no `organization_id`), used by the legacy app and Laravel | `bar_management_db.roles` |
| A table tab already records an **assigned waiter** (`table_sessions.assigned_waiter_id`), chosen from active staff when the tab is opened. Today the waiter is only a name on the tab; the waiter cannot sign in as a waiter | legacy `open_table_session`, Laravel `OpenTab` |
| Ordering already works on a tab: **draft round** (add, change, remove products) → **Serve** (stock leaves, the round goes on the bill) → **Settle** (payment, cash session needed for cash) → **Close** | `table_service.php`, `TableSessionController` |
| The new tab page (`/tables/tabs/{id}`, F2b) has a product screen with search and categories, tap to add, from `GET pos/products` | `lib/catalogue.js` |
| All tab actions (open, rounds, serve, settle, close) are one ability `tables.serve` (manager, cashier); void/transfer/merge are `tables.manage` (manager) | `Abilities.php`, legacy `table_controller.php:42` |
| Offline: `table_draft_add`, `table_draft_update`, `table_serve`, `table_settle` all check `tables.serve` | `ProcessSyncItem.php:53-56` |

## 2. Proposal [R]

**The waiter takes orders, never money.**

| The waiter can | The waiter cannot |
|---|---|
| See the floor (tables, who serves which, open tabs) | Take payments or settle a tab |
| Open a tab on a free table (assigned to themself by default) | Close, void, transfer or merge a tab |
| Open the product screen of a tab: all active products, search, categories, tap to add, change quantities | Discounts, POS walk-in sales, cash sessions |
| Press **Send order**: the draft round is served (stock out, on the bill) – *decision Q1* | See costs, reports, stock, purchases, customers, expenses |
| See the tab's bill so far (to tell the client) | Manage users or settings |

The cashier (or manager) settles and closes the tab, as today.

### 2a. What the waiter sees on the product screen

Everything `GET pos/products` already sends, which is the cashier's POS catalogue: product name,
brand and code, category, each **selling unit with its selling price** (e.g. bottle, crate), the stock
in base units and a **low stock / out of stock** mark. While ordering: the lines of the round with
quantity × price and the round total, and the tab's bill so far (served rounds, total).
**Never shown:** cost prices, margins, other figures reserved to managers. No API change for this part.

### 2b. My orders (new page for the waiter)

| Shows | From (existing data, no schema change) |
|---|---|
| Number of orders (rounds) the waiter sent in the period | `orders` with served items `served_by` = the waiter |
| Each order: time, table, items, value, **status**: *Being prepared* (draft), *Sent* (served, tab still open), *Paid* (tab settled and closed), and *Voided* items marked | `orders.state`, `order_items.state`, the tab's state |
| **Value of the orders sent**: Σ quantity × selling price of the served, not voided items | `order_items.unit_price_snapshot × quantity` |
| **Money paid on their tabs**: what was actually paid on the tabs assigned to them (after discounts) | `sales` of `table_sessions.assigned_waiter_id` = the waiter |
| Period choice | today (default), their shift, or a date range (Q5) |

Only the waiter's own figures; a manager sees every waiter (optional filter). This needs **one new
read-only endpoint**, e.g. `GET tables/my-orders?from&to` (approval needed, like D-084). Tabs opened by a
waiter are assigned to them by default, so the paid figure works for new tabs; tabs from before have no
waiter recorded.

**Screens.** A waiter signs in to **Tables and tabs** (their home page): the floor, then the tab page
with the product screen and the order button. On a phone the product screen is the main view.

## 3. What changes

| Layer | Change |
|---|---|
| **Data** | One new row in `roles`: `waiter`, "Take table orders; no payments", added by a new additive Laravel migration run on the copies (`umucyo_dev`, `umucyo_laravel_test`) only. The live database gets it with the tables cutover, with a verified backup and its own approval (CLAUDE.md §6) |
| **Abilities (Laravel)** | Split `tables.serve`: new `tables.order` (floor, open, show, draft items, serve) for manager, cashier, **waiter**; `tables.serve` keeps settle and close (manager, cashier). The product catalogue route accepts `tables.order` as well as `pos.sell`. No change for existing roles |
| **Offline sync** | `table_draft_add`, `table_draft_update`, `table_serve` → `tables.order`; `table_settle` stays `tables.serve` |
| **Legacy app** (live today) | **No change** (Q2 b). Until the cutover the live database has no waiter role, so no waiter account can exist there |
| **Pages (Laravel)** | Navigation: waiter sees Tables and tabs only (home goes there); tab page hides payment/close for the waiter; users page offers the Waiter role |
| **My orders (§2b)** | New read-only endpoint `GET tables/my-orders` (tenant-scoped; a waiter gets only their own rows, a manager may filter by waiter) and a page `/tables/my-orders` with period bar, count, the money figures and the list with status. Navigation item for waiter, cashier and manager |
| **Tests** | Role matrix (waiter allowed/refused per route), cross-tenant, offline sync per role, legacy reference tests, browser test of the waiter flow at phone and tablet width |

No change to prices, totals, stock rules or payments.

## 4. Decisions for the owner

Q1–Q3 are decided (top of this file). Still open:

- **Q4 – Money figures on My orders.** (a) Show both: the value of the orders they sent, and the money actually paid on their tabs (recommended; they differ when the cashier gives a discount or the tab is still open). (b) Only the value of the orders they sent.
- **Q5 – "Their shift".** No shift record exists. (a) Today, plus a date range; no separate shift (recommended). (b) Shift = since they signed in today. (c) Add real shifts (clock in / clock out): a new table, a separate feature.
- **Q6 – Approve the new read-only endpoint** `GET tables/my-orders` for §2b.

Earlier questions (answered):

- **Q1 – Who sends the order?** (a) The waiter presses Send order and it is served at once (recommended: simple, the bar sees it on the bill). (b) The waiter only prepares the round; a cashier or manager presses Serve.
- **Q2 – Which app?** (a) Both: the live legacy app now, and the new app (recommended if waiters should start before the cutover). (b) New app only: usable when the tables module is switched over.
- **Q3 – Which tables?** (a) All tables (recommended for a small team). (b) Only the tabs assigned to them, plus free tables.

## 5. Risks

- The `roles` table is shared by both apps: an old app without the legacy change would show a waiter
  account but refuse every page (safe, but useless). That is why Q2 matters.
- A waiter pressing Send order takes stock out at once; mistakes are fixed by a manager's void (unchanged).

## 6. Built 2026-12-14 (D-102), accepted (D-103)

- **Role:** migration `2026_12_13_000001_add_waiter_role` (insert-only; its `down()` refuses), run on
  `umucyo_dev`, `umucyo_laravel_test` and `umucyo_f1_browser_test` after a `mysqldump` of the first two. Not
  run on `bar_management_db`.
- **Abilities:** `tables.order` (floor, open a tab, draft and send rounds, My orders), `tables.catalogue`
  (`GET pos/products` for the tab page), `tables.serve` (settle and close; checked before validation).
  Offline items follow the same split (`table_draft_*`, `table_serve` → `tables.order`; `table_settle` →
  `tables.serve`). A waiter's offline snapshot has products and categories only.
- **API:** `GET tables/my-orders` (documented in `docs/api/openapi.json`, 119 operations).
- **Pages:** home sends a waiter to `/tables`; the menu shows only "Tables and tabs" and "My orders"; a
  waiter opening a tab is assigned to it; the tab page says "Send order" and shows no cash session,
  payment or closing; `/tables/my-orders` for every table role, with a member picker for owner and manager.
- **Statuses:** `preparing` (draft), `sent` (served, tab open), `tab_closed` (the proposal's "Paid"),
  `not_sent` (a dropped draft).
- **Tests [V]:** new `MyOrdersApiTest` (5) and `WaiterPagesTest` (4); waiter rows added to `RoleMatrixTest`,
  `TablesRolesTest`, `SyncRolesTest`; menus in `F1ShellAuthTest`; API doc count in `OpenApiCoverageTest`.
  All of these passed on their own runs. Browser: waiter sign-in, open tab, send a round, My orders at
  390/768/1440 px; manager "Everyone" view at 768 px.
