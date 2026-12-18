# What remains – 2026-12-17

Checked against Git, the databases and the running app on 2026-12-17. **[V]** verified that day, **[R]** read from the
cited document. Details of each O-number: [BACKEND_OPEN_ITEMS.md](BACKEND_OPEN_ITEMS.md).

## 1. Where the work stopped

- Last commit `d64a270` (D-130, e-mail code at sign-up, 2026-12-15). Branch `phase-4-b1-laravel-foundation`, everything committed
  and pushed; no PR, nothing merged to `master` (57 commits ahead). [V]
- Built and accepted in the new app: backend B1–B13, pages F0–F6, platform console F6b with billing and security, waiter role and
  areas, landing page, self sign-up, privacy and terms pages. Every menu item opens a real page. [V]
- **Not built: F8 (cutover).** F7b (offline tables, waiter orders, tab payments, expenses) was built the same day and accepted (D-135, D-136, `F7B_OFFLINE_REPORT.md`). F7a (offline POS) was built later the same day
  and accepted (D-134, `F7A_OFFLINE_REPORT.md`). [V]
- The old PHP app is still the only system on the live database. The new app runs on copies only. [V]
- Tests 2026-12-17: full Laravel suite 422 passed, 8 skipped, 0 failed (30,260 assertions, 22 minutes). The browser scripts and the
  old app's tests were not run that day. [V]

## 2. What the live database holds [V]

`bar_management_db`: 2 organizations, 4 users, 7 products, 3 customers; **0 sales, 0 purchases, 0 payments, 0 expenses, 0 stock
movements, 0 debts**. The 154 areas, 162 tables and 152 tabs are test residue (O4). Last activity: a sign-in on 2026-12-09.

So there is no sales history to carry over today. Switching everything to the new app at once, before real trading starts, is
simpler than the planned module-by-module switch. **Decided by the owner (D-131).**

## 3. Remaining work, in the recommended order

| # | Work | Who | Depends on |
|---|---|---|---|
| 1 | ~~Back up the live database~~ **Done 2026-12-17:** `C:\umucyo-backups\2026-12-17_150510_live_bar_management_db_10.11.sql`, restored into `umucyo_live_20261217_restorecheck_test` and equal (31/31 tables by checksum and row count, 76 foreign keys, 178 index entries). [V] Still open: a copy outside this laptop; the file is not encrypted | Owner gives a second place | – |
| 2 | **F7 offline:** service worker, manifest, cached catalogue, queue for POS sales, table rounds and tab payments, expenses; over the finished `sync/data` and `sync/push`. Includes O8 (tab payments and expenses offline) and O9 (wait on a 429 answer). Proposal written: `F7_OFFLINE_PROPOSAL.md`, waiting for the owner's answers | Claude | Q1–Q5 of the proposal |
| 3 | **Cutover plan (F8):** migrations on the live database (O21, O25, O26, O28, O31 and `terms_acceptances`: 15 tables missing, plus the `waiter` role, `card` and names per bar), test residue and organization `te2` (O4), memberships for existing users, real passwords, rehearsal on a fresh copy, way back | Claude writes, owner approves | 1, decision 1 |
| 4 | **Server:** Linux server, domain, HTTPS, scheduled tasks (overdue invoices), encrypted off-server backups with a tested restore, safe copy of `APP_KEY` (O19, O29, O33) | Claude prepares, **owner runs** | Decision 3 |
| 5 | **E-mail account (SMTP):** needed for password reset and the sign-up code (O22, O32, O36) | Owner | 4 |
| 6 | **Legal texts:** fill the open points, lawyer's review, registration with the Data Protection Office (O38, `docs/legal/README.md`) | Owner | 4 (place of the data) |
| 7 | **Acceptance in the bar:** a full day on the new app with owner, cashier, waiter and stock manager, on the real devices | Owner and staff | 3, 4 |
| 8 | Open the public page and self sign-up (`LANDING_PAGE`, `LANDING_REGISTRATION`, demo contact O37) | Owner | 5, 6 |
| 9 | Retire the old app | Claude on approval | 7 |

Steps 5, 6 and 8 are needed for selling to other bars. The owner's own bar can start after 1–4 and 7.

## 4. Decisions the owner must give

1. ~~Cutover~~ **Decided (D-131): everything at once.**
2. ~~Offline~~ **Decided (D-131): F7 before the first real use.**
3. **Server (the owner answers later):** which company and country. The law asks for storage in Rwanda or a certificate (`docs/legal/README.md`).
4. **The owner answers later:** legal name, address, TIN, VAT and how bars pay: needed by the legal texts and the printed invoice (O29, O38).

## 5. Smaller items (none blocks the owner's own bar)

| Item | Ref |
|---|---|
| Spreadsheet exports can carry a formula typed as a name (`=`, `+`, `-`, `@`). Small security fix, recommended before other bars join | O27 |
| Record numbers share one sequence across bars | O2, O35 |
| Cancelling a purchase does not reverse its supplier payments | O6 |
| Strict SQL mode review | O3 |
| Three old tests (`acceptance`, `render`, `console_login`) have no guard against the live database [V] | `CLAUDE.md` §14 |
| Five leftover `tests/_test_head*.php`; GitHub checks run only lint and paths, not the Laravel suite [V] | O12 |
| No tool deletes a person or a whole bar; terms are not asked again when they change, nor for bars opened by the super admin | `docs/legal/README.md` |
| Texts in Kinyarwanda | `docs/legal/README.md` |
| Later products: invitations, several outlets (the Group plan), online payment, import, organization logo and address | O5, O15, O16, O23 |

## 6. Starting the app on this computer

MariaDB 10.11 is not a Windows service: after each restart of the computer, start it from `C:\xamp84\xampp-control.exe`, or the old
app shows "Service temporarily unavailable". Then, for the new app on the throwaway test database, in `platform/` (Git Bash):

```bash
DB_DATABASE=umucyo_f1_browser_test APP_ENV=local MAIL_MAILER=log APP_URL=http://localhost:8001 \
SANCTUM_STATEFUL_DOMAINS=localhost:8001,127.0.0.1:8001 C:/xamp84/php/php.exe artisan serve --port=8001 --no-reload
```
