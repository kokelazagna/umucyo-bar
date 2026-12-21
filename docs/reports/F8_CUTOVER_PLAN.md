# F8 – Switching the bar to the new app (plan, 2026-12-18)

Status: **plan; option B chosen by the owner (D-139), the other answers of §7 still open.** Nothing was changed on the live database. Decided earlier: switch
everything at once, before real trading (D-131); offline first (F7, done: D-134, D-136). **[V]** checked on 2026-12-18.

## 1. Where we start [V]

| | Live `bar_management_db` (3307, this laptop) |
|---|---|
| Real business data | none: **0 sales, 0 purchases, 0 expenses, 0 stock movements**, 1 cash session |
| Master data | organization 1 "Default Organization": 7 products, 2 customers, 4 users (`admin` owner, `manager`, `cashier`, `stock`, all with the local seed password) |
| Test residue | 154 areas, 162 tables, 152 open tabs (all organization 1, O4); organization 2 "Second Organization" (`te2`) with 1 customer; 315 audit rows |
| Schema | 31 tables, legacy migrations 001–003. **Missing 16 tables and 13 Laravel migrations** that exist only on the copies: memberships, platform admins, `card`, password reset, preferences, plans and subscriptions, `waiter` role, `waiter_assignments`, billing, platform security, names per bar, `terms_acceptances` (O21, O25, O26, O28, O31) |
| Protection | Laravel refuses this database by name (`AppServiceProvider::LIVE_DATABASE`), and the commands `migrate`, `umucyo:adopt-baseline`, `umucyo:reconcile-memberships` and `umucyo:platform-admin:create` refuse it too |
| Backup | `C:\umucyo-backups\2026-12-17_150510_live_bar_management_db_10.11.sql`, restore checked. Only on this laptop, not encrypted |

Because there is no sales history, the switch can be a **clean start**. Nothing has to be carried across except a few products,
customers and people.

## 2. Two ways to do it

| | **A. Upgrade the live database in place** | **B. Clean start on the server (recommended)** |
|---|---|---|
| How | Back up, allow Laravel on `bar_management_db`, record the baseline, run the 13 migrations, add memberships, then clean the test residue | New empty database on the server: the legacy schema (no rows), the baseline, the 13 migrations. Then the bar, its people and its products are entered through the app |
| Test residue | Must be deleted or kept: 154 areas, 162 tables and 152 open tabs would show on the floor. Deleting needs its own approval | Stays behind in the old database, which is kept as an archive. **Nothing is deleted** |
| Data carried | Everything, including the residue | Only what the owner chooses. 7 products and 2 customers take about 15 minutes to type; or a reviewed copy of those rows |
| Risk | Writes on the only real database; the residue cleanup touches many rows | The old database is never written; a mistake means starting the new one again |
| Way back | Restore the backup | The old app on the old database, untouched |

**Recommendation: B.** It needs no deletion, never writes the live database and gives a server database with a clean history.
Option A is only better if the owner wants the 315 audit rows or the old record numbers kept in the same database.

## 3. Steps for B

Each step names who runs it. Steps on the server are run by the owner (`CLAUDE.md` §15); Claude prepares the commands.

**Before the day (needs the server, §7 Q6)**
1. **Server ready** (O19): Linux, Nginx, PHP 8.4-FPM, MariaDB 10.11, domain, HTTPS, the daily scheduler (`umucyo:billing:mark-overdue`), a
   new `APP_KEY` stored in a safe place outside the server (O33), e-mail account if available (O22). Runbook: `docs/operations/SERVER_SETUP_GUIDE.md` (2026-12-18).
2. **Done (D-141, 2026-12-18).** **One approved code change**: Laravel refuses databases by a fixed name. For the server, the refused list and the allowed database
   come from the server's settings, so the server database can be used and `bar_management_db` stays refused everywhere else. With
   tests. (Needs approval: it lifts a safety guard for one named database.)
3. **Done (2026-12-21, §8).** **Rehearsal on this laptop**, on a throwaway database `umucyo_f8_rehearsal_test`: build it exactly as step 5, enter the bar, sign in
   with every role, sell, take an order offline, close the cash session. Written result in this report.

**The day (about 2 hours, outside opening hours)**
4. **Freeze the old app**: no more sales on it. Last backup of `bar_management_db` (checked and copied off the laptop).
5. **Build the server database**: `database/server_start.sql` (the legacy structure without rows: 31 tables,
   76 foreign keys, the four base roles, `schema_migrations` with 001–003), then `umucyo:adopt-baseline`, then `migrate` (13 migrations). Compare the result with
   `umucyo_dev`: same tables, keys and indexes.
6. **Platform admin**: `umucyo:platform-admin:create` for the owner, then turn on the authenticator app.
7. **The bar**: from the console, New organization with its real name and plan; the owner account. The owner then adds the staff in
   Administration → Users, each with their own password, and the waiters' areas in Floor setup.
8. **Master data**: categories, products with units and prices, suppliers, customers (typed, or the reviewed copy of the 7 products
   and 2 customers, §7 Q2). Opening stock as a purchase from "Opening stock", paid by bank, with the real costs (never an
   adjustment, §8): every unit has a movement and the right cost.
9. **Check**: every role signs in and sees only its menu; a test sale paid in cash, then cancelled; a cash session opened and closed.
   Each device: sign in once with the internet, after the stock is entered, so it is ready offline (F7).

**After**
10. **First real day** with owner, cashier, waiter and stock manager on the real devices (remaining work, step 7). Claude reads the day's
    figures with the owner: sales, cash, stock.
11. **Old app**: kept read-only for 30 days, then retired on approval (step 9). Its database stays as a backup.

## 4. Way back

- Until the first real sale: drop nothing, simply keep using the old app; the old database was never touched.
- After real sales on the new app: going back means typing those sales into the old app. Before switching back, every device must have
  sent its waiting work ("Review" empty), or it is lost to the old app.
- A failure in step 5 or 8: empty the server database and start step 5 again (a new database, never `migrate:fresh`).

## 5. What can go wrong

| Risk | What protects |
|---|---|
| Laravel reaches the wrong database | The refused-name guard stays; the server allows only its own database by name |
| Lost `APP_KEY` | Authenticator codes and sessions stop working; kept in a safe place, `umucyo:platform-admin:recover` exists |
| A device still holds offline work for the old app | The old app is frozen first; the new app never accepts the old app's queue (different paths and keys) |
| Wrong prices or stock typed in | Step 9 checks; quantities can be corrected with an adjustment; a wrong cost by cancelling the opening purchase and entering it again, before sales |
| No e-mail yet | Password reset by the owner in Administration; sign-up stays closed |

## 6. Outside F8, still needed

E-mail account (O22, O32, O36), legal texts and Data Protection Office (O38), business details for the invoice (O29), the
spreadsheet-formula fix before other bars join (O27). Public sign-up opens only after these.

## 7. Questions for the owner

1. ~~A or B?~~ **Decided (D-139): B**, the clean start on the server.
2. **The 7 products and 2 customers:** typed again (recommended, a quarter of an hour) or copied by a reviewed script?
3. **The test residue and "Second Organization":** with B they stay in the old database as an archive. Fine?
4. **The bar's real name** and which plan it uses.
5. **The people:** who works there, with which role, and which areas each waiter serves.
6. **The server:** company and country (data in Rwanda or a certificate), and the day for the switch.

## 8. Rehearsal, 2026-12-21 (real results)

On this laptop: a production copy of commit `1dbd51f` (installed without development packages, settings cached), an empty database
`umucyo_f8_rehearsal_test` and a database user with exactly the rights of the server guide. The live database was only read, for its
structure. Script: `platform/tests/Browser/f8-rehearsal.mjs`; the connection was really cut.

| Part | Result |
|---|---|
| Empty database built with the guide's steps | 48 tables, 5 roles; structure identical to `umucyo_dev` |
| Platform admin, plan, two bars, five roles, tables, products | passed |
| Each role sees only its menu; the server refuses the rest | passed |
| Without internet: 2 counter sales and 1 waiter order, sent by themselves later | passed, each once |
| Day's figures against hand calculation: cash 56,700, revenue 10,800, cost 8,400, net profit 900, stock value 87,600, debt 2,000 | exact |
| The second bar sees nothing of the first | passed |
| Backup with the app user, restored into a second empty database | 48 tables, same row counts and checksums |
| **Total of the last run** | **42 of 42; nothing in the error log** |

**Found and corrected in the guide**
1. The database step did not work as written: the dump used `DROP`, which the app's user may not do, and had no roles.
   `database/server_start.sql` replaces it.
2. **Opening stock as an adjustment has cost 0** (the same rule as the old app): in the rehearsal the average cost of a product
   became 400 instead of 800, so profits would be too high. Enter it as a purchase paid by bank. It shows once in the purchases of
   that day and does not touch the cash drawer.
3. Staff sign in on their devices after the stock is entered, not before.
4. The numbers of tables and migrations, and three settings missing from `.env.example`.

**Not rehearsed:** the Linux server itself (Nginx, HTTPS, the daily tasks), the encryption and second place of the backup, the
authenticator app, a real phone and a receipt printer. The two rehearsal databases stay on this laptop; nothing was deleted.
