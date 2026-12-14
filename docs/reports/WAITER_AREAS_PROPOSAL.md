# Waiter areas, product-first ordering and role duties – proposal

Date: 2026-12-14 · Branch `phase-4-b1-laravel-foundation` · Follows D-102/D-103 (waiter role, accepted)
Status: **decisions taken 2026-12-14 (D-105): every recommended option (Q1 a, Q2 a, Q3 a, Q4 a, Q5–Q7 approved); built on the copies (D-106), awaiting owner acceptance; see §8.**

Labels: **[V]** verified in code, database or page this day · **[R]** recommendation · **[A]** assumption.

## 1. What the owner asked (2026-12-14, chat)

> "Manager is the one who assign tables to waiter but if manager assign waiter to area means tables inside
> that area belong to that waiter and on tables, show products first waiter choose from them and in order
> page also choose table from assigned to waiter and analyse and check how it works because it has that
> feature: https://kayko.rw/ and write down what each user supposed to do"

Three requests:

1. **Assignment:** the manager assigns waiters. Assigning a waiter to an **area** makes every table in that
   area theirs. The manager can also assign single tables.
2. **Product-first ordering:** the waiter's order screen opens on the **products**. The waiter picks
   products first, then chooses the **table** from their assigned tables only.
3. **Role duties** written down for every user (§5).

## 2. What Kayko shows (public pages read 2026-12-14) [V]

Pages read: `kayko.rw/`, `/solutions/food-beverage`, `/products/venues`, `/products/sales-pos`,
`/products/people`. No Kayko account was used, so the signed-in app was **not** seen.

| Kayko (public page) | What it says |
|---|---|
| Venues: "A floor plan for rooms and tables" | "Set up rooms, tables, and service areas once." Rooms, tables and **sections** in one view; status free, occupied, reserved, bill open |
| Food & Beverage: "Orders by table and takeaway" | Open an order per table or takeaway, add items as guests decide, take payment when ready; open orders show table, item count, minutes open, amount |
| Sales & POS | The product screen comes first: search, category chips, product tiles with **price and stock**; the current order beside it ("Table 4 · Order #2217"); hold and resume orders; split payment; "Manager approval for discounts above your limit" |
| Sales & POS: "Today by staff" | "Individual staff logins with their own permissions"; sales by staff and location: "Know who sold what" |
| People | Staff records with role and branch; shifts with a **place** ("Counter", "Kitchen", "Floor"); "Give them a login only for the work they should see" |

**What the public pages do not show:** a screen that assigns a waiter to a section, or a waiter limited to
their own tables. The idea "service areas + staff with permissions + sales per staff" is there; the exact
assignment rules below are **our design**, not copied from Kayko. To see Kayko's real screens, the owner
would need a demo account (their "Book a demo").

## 3. What exists today [V]

| Item | Today |
|---|---|
| `bar_areas` (id, organization_id, name, sort_order, active) | No waiter column |
| `bar_tables` (id, code, area_id, capacity, status, active, floor_position) | No waiter column; tenant only through `area_id` |
| `table_sessions.assigned_waiter_id` | The **only** waiter link: chosen when a tab opens (any active user of the organization, including a stock manager); cannot be changed afterwards |
| Floor setup page | **None in the new app.** Areas and tables exist only through `POST/PUT areas`, `tables` (`settings.manage`); the legacy app has the screen |
| Waiter's tab page (D-102) | Products first on the left, the round on the right; the table is already chosen (the tab is open) |
| Waiter's floor (D-102) | All tables of all areas; a waiter opening a tab is assigned to it |

Also seen, not part of this change: `bar_areas.uq_area_name (name)` and `bar_tables.uq_table_code (code)`
are still unique across **all** organizations (next to the per-organization keys). Two organizations cannot
both have an area "Terrace" or a table "T-01". Listed for `BACKEND_OPEN_ITEMS.md`; changing it is a
separate schema decision.

## 4. Proposal [R]

### 4a. Assignment (manager)

- **New table `waiter_assignments`** (additive; new app only, like D-102 Q2):
  `id, organization_id, user_id, area_id NULL, table_id NULL, assigned_by, created_at`. Each row is either
  an area or a table (exactly one is set). Unique per (organization, user, area) and (organization, user,
  table). Foreign keys `ON DELETE RESTRICT`. The organization comes from the session only.
- **Which tables a waiter has** = the tables of their areas **plus** their single tables.
- **New page "Floor setup"** (`/tables/setup`, `settings.manage`: owner and manager):
  - areas: add, rename, order, deactivate;
  - tables: add, edit, deactivate;
  - **Waiters** per area (several allowed, §6 Q1) and per single table.
  
  Only users with the role `waiter` are offered. Cashiers and managers keep access to every table.
- **Audit:** every assign and unassign is written to `audit_logs` (who, which waiter, which area or table).
- **Endpoints (new, need approval):** `GET/POST/DELETE waiter-assignments`.

### 4b. What the assignment changes

| Who | Effect |
|---|---|
| Waiter | Floor and order screen show **only their tables** (§6 Q2). Opening a tab or ordering on another table answers 403, checked on the server, not only hidden |
| Opening a tab | `assigned_waiter_id` is filled from the assignment (the table's waiter, else the area's waiter); the manager or cashier may still pick another |
| Manager, cashier | Unchanged: every table. The floor shows the assigned waiter on each tile, and can filter "tables of waiter X" |
| My orders | Unchanged; "Paid on my tabs" now follows the assignment automatically |
| Waiter picker | Lists only active users with the role `waiter` (today: every active user) |
| Change the waiter of an open tab | Manager only, audited (today impossible); needed when a waiter leaves an area mid-service |

### 4c. Product-first order screen (waiter)

New page **"Take an order"** (`/tables/order`), the waiter's home instead of the floor:

1. **Products first:** search, category chips, tiles with name, selling price per unit and stock (the
   catalogue the tab page already uses, no costs). Tap to add; units chosen as today.
2. **The round** builds up on the side (phone: a bottom bar "Round · 3 items · 4,200 RWF").
3. **Choose the table:** a list of **the waiter's tables only**, each shown as free or with its open
   bill. If the waiter has a single table, it is chosen for them.
4. **Send order:** on a free table a tab opens (waiter assigned) and the round is served. On an
   occupied table the round goes onto its open bill.

**Server [R]:** one new endpoint `POST tables/orders {table_id, items[], client_id}`:
- opens the tab if needed, adds the lines and serves, in **one transaction**;
- a required `client_id` makes a double tap or a retry safe (same rule as settle, P-033);
- stock is checked and taken out exactly as "Send order" does today.

Doing this with today's three calls (open, add each line, serve) could leave half an order if the
connection drops, so a single endpoint is recommended. Offline queuing of this new action is **not**
included; it would be a later step together with the offline module.

The floor and the tab page stay as they are for adding to an open tab.

## 5. What each user is supposed to do

From the permission map (`platform/app/Support/Auth/Abilities.php`) [V], with this proposal's changes
marked **(new)**.

| Role | Does | Does not |
|---|---|---|
| **Owner** | Everything a manager does, plus: users and their roles, audit log, organization name, data export. Sees every figure and cost | — |
| **Manager** | Runs the business day: **Floor setup and waiter assignments (new)**; point of sale; tables (open, order, settle, close, void, move, merge); discounts and credit-limit override; cancel a sale; cash sessions, deposits and withdrawals; customers, credit limits, debt payments; expenses; products, categories, suppliers, units, prices; stock adjustments and purchases; all reports; dashboard. Sees costs. Can see any waiter's orders | Users, audit log, organization settings, data export |
| **Cashier** | Point of sale (counter sales); opens own cash session and closes it with the count; tables: open tabs, add and send rounds, **take payment (settle) and close tabs**; customers and debt payments; sales history; dashboard; My orders | Discounts, cancelling sales, void, move or merge on tabs, cash deposits and withdrawals, expenses, stock, purchases, products, reports. Never sees costs |
| **Waiter** (D-102) | **Takes orders**: products first, then **one of their tables (new)**, then "Send order" (stock out, onto the bill). Opens tabs on their tables; sees selling prices and stock; My orders (count, status, value sent, money paid on their tabs) | Payments, closing tabs, cash, counter sales, discounts, void, other waiters' tables **(new)**, customers, products, stock, reports, dashboard. Never sees costs |
| **Stock manager** | Products, categories, suppliers, units and prices; stock adjustments and movements; purchases (draft, confirm, pay, cancel); stock reports; dashboard | Sales, tables, cash, customers, expenses, money reports |
| **Super admin – the platform owner** (separate sign-in `/platform`, own `platform_admins` accounts, P-017; owner's description 2026-12-14: "the owner of the system which will manage organizations, billing or subscriptions and other high level reports") | Runs the SaaS business, not a bar: **organizations** (list, search, create with the first owner, suspend, activate, see owners) [V built B11/F6b]; **platform admins** (add, disable, enable) [V API B13, no page yet]; **plans and subscriptions** (plan records, each organization's plan and status) [V API B13, informational only, read-only plan on the organization page]; **platform audit log** [V API B11, no page yet]; **billing** (invoices, payments, renewals, reminders) [not built: new commercial feature, needs product approval, CLAUDE.md §11/§17]; **high-level reports** (organizations by status and plan, sign-ups, activity, usage) [not built: needs a proposal] | Never works inside a bar: no sales, tables, stock, cash or customers of an organization, and no data across organizations unless the owner approves which figures (tenant privacy, CLAUDE.md §7) |

A day on the floor, with this proposal:

1. **Manager:** opens the day (cash session if they sell), and in Floor setup puts waiters on areas
   ("Claudine: Terrace; Eric: Inside").
2. **Waiter:** signs in on a phone and lands on "Take an order". Picks drinks, chooses one of their tables,
   presses Send order. Watches My orders.
3. **Cashier:** opens their cash session, takes payments on tabs (and counter sales), closes empty tabs.
4. **Manager:** voids mistakes, moves or merges tabs, reassigns a waiter if someone leaves. Closes the cash
   session with the count at the end and reads the reports.
5. **Stock manager:** receives purchases and adjusts stock; watches low stock.
6. **Super admin (platform owner):** not on the floor. Creates a new bar's organization and its first owner,
   sets its plan, suspends an organization that stops paying, and reads platform-level figures.

**Super admin: what exists and what is missing (2026-12-14)** [V from `platform/routes/api.php` and `routes/web.php`]

| Area | API | Page | Gap |
|---|---|---|---|
| Organizations: list, search, create, suspend, activate, owners | yes (B11) | yes (F6b console) | create-organization form on the page to be checked |
| Platform admins | yes (B13) | no | page |
| Plans and subscriptions | yes (B13, informational) | read-only plan on the organization page | edit plans, set an organization's plan and status |
| Platform audit log | yes (B11) | no | page |
| Billing (invoices, payments, renewals) | no | no | product decision and approval: no prices, billing or payment provider today (O24, D-055) |
| High-level reports | no | no | proposal: which figures (counts by status/plan, sign-ups, last activity, usage) and whether any figure from inside organizations may be shown |

## 6. Decisions for the owner

| # | Question | Options | Recommended |
|---|---|---|---|
| Q1 | How many waiters per area? | a) several (they share the area) · b) one only | **a** (busy evenings) |
| Q2 | What does a waiter see on the floor? | a) only their tables · b) all tables, theirs highlighted, others read-only | **a** (simple, matches "belong to that waiter") |
| Q3 | Tables in an area with no waiter assigned | a) only manager and cashier serve them · b) any waiter may | **a** |
| Q4 | Does the assignment last until changed, or per day? | a) until the manager changes it · b) cleared every morning | **a** (no shifts yet, D-102 Q5) |
| Q5 | Schema: new table `waiter_assignments` on the copies (`umucyo_dev`, `umucyo_laravel_test`, browser test DB), after a backup; **not** on `bar_management_db` | approve / not | **approve** |
| Q6 | New endpoints `waiter-assignments` (list, add, remove) and `POST tables/orders` (one-step order with `client_id`) | approve / not | **approve** |
| Q7 | Build the **Floor setup** page (areas, tables, waiters) now, since assignment needs it | a) now, with this · b) assignment only, areas and tables later | **a** |

## 7. Risks

- **Schema change:** additive only; the legacy app never reads the new table. The live database gets it
  only at the tables cutover, with separate approval.
- **Tenancy:** a waiter, area or table from another organization must answer 404 or 422. Cross-tenant tests
  are written for every new endpoint.
- **Existing open tabs** keep their waiter; the assignment applies to tabs opened afterwards.
- **A waiter removed from an area** keeps their open tabs (the bills still need paying). The manager can
  reassign the tab (today there is no "change waiter on a tab"; proposed as part of 4b).
- **Strict tables (Q2 a)** means a waiter cannot help on another area without the manager reassigning.
  That is the intended control; Q2 b is the softer choice.

## 8. Built (D-106, 2026-12-14) [V]

- Table `waiter_assignments` (organization, waiter, area **or** table, assigned by, created at; uniques per waiter and target; foreign keys RESTRICT), on `umucyo_dev`, `umucyo_laravel_test`, `umucyo_f1_browser_test` only, after mysqldump backups.
- `app/Support/Tables/WaiterTables.php`: a member without `tables.serve` (the waiter) gets only their tables in `GET tables` and `GET table-sessions`; opening, viewing, adding, serving and offline `table_*` sync items are refused (403 / rejected) elsewhere. A tab assigned to them stays theirs.
- `POST tables/orders`: open (if needed) + lines + serve in one transaction, `client_id` idempotent (409 on reuse), 422 when the tab has a round being taken.
- `GET/POST waiter-assignments`, `DELETE waiter-assignments/{id}` (owner, manager; audited), `PUT table-sessions/{id}/waiter` (owner, manager; audited).
- Pages: **Floor setup** `/tables/setup` (create and rename areas and tables with the bar's own names, e.g. "VIP lounge", "Terrace", tables "T07", "VIP 1", "Sofa"; give waiters), **Take an order** `/tables/order` (waiter home), floor tiles naming the waiters, "Change waiter" on the tab.
- Tests: `tests/Feature/Tables/WaiterAreasTest.php` (8), updated role, page, navigation, schema and API-count tests.
- Open (O25): area names and table codes are still unique across **all** organizations in the adopted schema (`uq_area_name`, `uq_table_code`), next to the per-organization uniques; two bars cannot both name an area "Terrace". Dropping the two global uniques is a schema change for owner approval.

