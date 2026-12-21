# Project Status – ServeGrid (formerly Umucyo Bar BSSBMS)

**Updated:** 2026-12-17 · **Branch:** `phase-4-b1-laravel-foundation` @ `d64a270` (in sync with
`origin`; `master` untouched at `5bdf5ce`; no merge, no PR)

### Rebranding (2026-12-21, D-142)

The software is now **ServeGrid**, a CodeBridge Academy product; Umucyo Bar stays an organization that uses it. Built in
`platform/`, not committed yet: `docs/reports/SERVEGRID_REBRANDING_REPORT.md`.

### Where the project is now (2026-12-17)

- Backend B1–B13, pages F0–F6, platform console with billing and security, waiter role and areas, landing page and self
  sign-up are built, accepted, committed and pushed (D-001…D-130). They run on the copies only.
- **F7a (offline point of sale) built, accepted, committed and pushed** (D-133, D-134, `docs/reports/F7A_OFFLINE_REPORT.md`).
- **F7b (offline tables, waiter orders, tab payments, expenses) built on the copies and accepted** (D-135, D-136, `docs/reports/F7B_OFFLINE_REPORT.md`). Not committed yet.
- **Not built: F7b (offline tables, waiter orders, tab payments, expenses) and F8 (cutover).** The old app is still the only one on the live database.
- **What remains, in order, with the owner's decisions:** `docs/reports/REMAINING_WORK_2026-12-17.md`.

### Earlier state (2026-12-07, kept as history)

- **Stage:** backend first (D-019). **B0–B9 are done, accepted, committed and pushed.**
  B9 (reports and dashboard) was accepted on 2026-12-07 ("Accept B9", D-037) and committed
  (`6141520` legacy F1, `8e883c9` B9) and pushed the same day (D-038).
  B8 (tables and tabs) was accepted on 2026-12-07 ("Accept B8", D-032) and committed and pushed
  the same day (D-033).
- **Production:** the legacy PHP app is still the **only** working system and the only
  writer. Laravel (`platform/`) is not user-facing and runs only on the copies
  `umucyo_dev` / `umucyo_laravel_test`.
- **Database:** no schema change since migration 003 (D-023). The real
  `bar_management_db` (MariaDB 10.11, port 3307) was only read. MariaDB 10.11 must be
  started after every reboot (it was down on 2026-12-07 and was started again).
- **B8 in numbers [V, 2026-12-07]:**
  - 19 endpoints;
  - parity with the real legacy controllers 127/127 steps and 17/17 tables (PHP 8.2 = 8.4);
  - concurrency proven (open, serve, settle, merge);
  - Laravel 164 passed / 3 skipped;
  - legacy 92/92, 31/31, 15/15, 20/20, cross-tenant 41 + known C5.

  Report: `docs/reports/B8_TABLES_REPORT.md`.
- **B9 in numbers [V, 2026-12-07]:**
  - 4 endpoints, 15 reports, CSV and XLSX exports, dashboard;
  - parity with the real legacy report and dashboard functions: 24 requests (JSON + CSV) and the dashboard (PHP 8.2 = 8.4);
  - one-year benchmark (110,000 sales): page 0.77 s, full CSV 7.9 s, full XLSX 19.4 s, 2.4 MB peak memory;
  - Laravel 179 passed / 4 skipped; legacy 92/92, 31/31, 15/15, 20/20, 29/29, cross-tenant 41 + known C5.
  Report: `docs/reports/B9_REPORTS_DASHBOARD_REPORT.md`.
- **Uncommitted now:** only `tests/reference/legacy_report_fingerprint.json` (line endings
  only, kept out on purpose).
- **Next:**
  1. ~~Owner accepts B8~~ – accepted 2026-12-07 (D-032), including U8, U9 and R1.
  2. ~~Two commits~~ – `d3393b6` (legacy T1–T7) and `2791393` (B8), 2026-12-07.
  3. ~~Push~~ – pushed 2026-12-07 (D-033).
  4. **B9 reports and dashboard:** design proposal written 2026-12-07 (D-034),
     `docs/reports/B9_REPORTS_DASHBOARD_DESIGN_REPORT.md` (revision 2), **approved 2026-12-07 (D-035, P-037…P-045)**.
     Legacy F1 fix (P-040) `6141520`. B9 built 2026-12-07 (D-036), accepted (D-037, including W1–W4),
     committed as `8e883c9` and pushed with `6141520` (D-038).
  5. **B10 offline sync API:** design proposal (D-039), approved 2026-12-07 (D-040, P-046…P-051).
     Legacy fixes Y1–Y3 and B10 built on the copies (D-041), `docs/reports/B10_OFFLINE_SYNC_REPORT.md`;
     **accepted by the owner 2026-12-07 ("Accept B10", D-042**, including Z1, Z2); committed `df6821f` (Y1–Y3) + `e2c4420` (B10), pushed (D-051).
  6. **B11 admin and platform:** design approved (D-044) and **built on the copies 2026-12-07 (D-045)** and **accepted (D-046)**,
     `docs/reports/B11_ADMIN_PLATFORM_REPORT.md`; legacy fixes K1–K3 (C5 closed); committed `a068d3c`, `25892c7`, pushed (D-051).
     Key findings: C5 (whole-DB backup/restore by any owner; never used on the real DB), U1 invalid user
     status stored as '', U2 last-owner check not locked.
  7. **B12 backend acceptance:** approved (D-048) and **built on the copies 2026-12-07 (D-049)**, `docs/reports/B12_BACKEND_ACCEPTANCE_REPORT.md`; **backend accepted (D-050)**; committed `d305dfb` and pushed (D-051). Next: frontend F0.
  8. **F0 frontend foundation:** proposal written 2026-12-07 (D-052), `docs/reports/F0_FRONTEND_FOUNDATION_PROPOSAL.md`, revised with the F0–F8 assessment `docs/reports/F0_F8_FRONTEND_ASSESSMENT.md` (D-053); **approved (D-054)**, packages installed; shadcn/ui as inspiration only (P-072), product references and design reference gallery (P-073); **built 2026-12-08 (D-060)**, `docs/reports/F0_FRONTEND_FOUNDATION_REPORT.md`; **accepted (D-061)**; committed `3d2b397`, pushed (D-066).
  9. **F1 application shell and authentication:** proposal (D-062), approved as recommended (D-063), **built 2026-12-08 (D-064)**, `docs/reports/F1_APP_SHELL_AUTH_REPORT.md`; **accepted (D-065)**; committed `e86f4de`, pushed (D-066).
  10. **F2 POS, tables and sales:** proposal written 2026-12-08 (D-067), `docs/reports/F2_POS_TABLES_SALES_PROPOSAL.md`; approved as recommended (D-068): F2a then F2b. **F2a (POS, sales history, receipt, cancel) built 2026-12-08 (D-069)**, `docs/reports/F2A_POS_SALES_REPORT.md`; **accepted (D-070)**; customers only for debtors (D-071); committed `a643661` and pushed (D-072). **F2b (floor and table tabs) built 2026-12-08 (D-072)**, `docs/reports/F2B_TABLES_TABS_REPORT.md`; **accepted (D-073)**; committed `42d3298` and pushed (D-074).
  11. **F3 dashboard:** proposal written 2026-12-08 (D-074), `docs/reports/F3_DASHBOARD_PROPOSAL.md`; approved as recommended (D-075); **built 2026-12-08 (D-076)**, `docs/reports/F3_DASHBOARD_REPORT.md`; **accepted (D-077)**; committed `332f358` and pushed (D-078).
  12. **F4 products, inventory, purchasing, suppliers, customers and debts, expenses, cash sessions:** proposal (D-078) approved as recommended (D-079), delivered as F4a, F4b, F4c. **F4a (products, categories, suppliers) built 2026-12-08 (D-080) and accepted (D-081)**, `docs/reports/F4A_CATALOGUE_REPORT.md`, with rows per page and bulk deactivate/activate (no bulk delete: records are never deleted). **F4b (inventory and purchases) built 2026-12-08 (D-083)**, `docs/reports/F4B_INVENTORY_PURCHASING_REPORT.md`, with an Actions column (view, edit, deactivate) on the lists and quantity and buying price on the purchases list (approved API addition D-084); then the owner's review fixes (D-086: invoice print, purchase payment state, customer only on credit, table floor redesign) and the dashboard custom period, one day or a range (D-085, additive API change on the owner's request); **accepted (D-089)**. **F4a and F4b committed together as `d6afd89` (D-087)**; F4b acceptance committed `d3dca50`. **F4c (cash sessions, expenses, customers and debts) built 2026-12-08 (D-090)**, `docs/reports/F4C_MONEY_REPORT.md`, no API or schema change; **accepted (D-091)**; committed `381406c`; F4a–F4c pushed (D-092).
  13. **F5 reports, print, CSV/XLSX exports:** proposal written 2026-12-08 (D-093), `docs/reports/F5_REPORTS_PROPOSAL.md`; **approved as recommended (D-094)**; **built 2026-12-08 (D-095)**, `docs/reports/F5_REPORTS_REPORT.md`; dashboard period bar like the reports and more charts on the owner's request (D-096), drawn as real charts (vertical bars and donuts, D-097); **accepted 2026-12-08 (D-098)**; committed `53faf0d` and pushed.
  14. **F6 administration and F6b platform console:** built 2026-12-10 (`docs/reports/F6_ADMIN_REPORT.md`, `docs/reports/F6B_PLATFORM_CONSOLE_REPORT.md`; the console was first labelled F7); reviewed 2026-12-13 and the 8 review findings fixed (D-099, including the approved `q` search API addition); **accepted 2026-12-13 (D-100)**; committed `bf1e0cb` and pushed (D-101).
  15. **Waiter role (D-102):** proposal `docs/reports/WAITER_ROLE_PROPOSAL.md`, all owner decisions taken 2026-12-13; **built 2026-12-14 on the copies (new app only)**: role `waiter` (migration `2026_12_13_000001_add_waiter_role`, run on `umucyo_dev`, `umucyo_laravel_test`, `umucyo_f1_browser_test`; not on `bar_management_db`), abilities `tables.order` / `tables.serve` / `tables.catalogue`, endpoint `GET tables/my-orders` (API 119 operations), page `/tables/my-orders`, waiter tab page (Send order, no payment). **Accepted 2026-12-14 (D-103)**; not committed.
  16. **Waiter areas (D-104 proposal `docs/reports/WAITER_AREAS_PROPOSAL.md`, D-105 decisions, built D-106 on the copies):** the manager gives waiters areas or single tables on Floor setup (`/tables/setup`, also where areas and tables are created and named); a waiter works only on their tables; Take an order (`/tables/order`) is products first, then the table, sent by `POST tables/orders` in one step. API 124 operations. Awaiting owner acceptance; not committed.
  17. **Super admin (D-107):** proposal `docs/reports/SUPER_ADMIN_PROPOSAL.md` (console pages, platform overview and reports, billing); decisions D-108: steps A and B to build, platform figures only, only Suspend blocks; plan prices approved (D-109). **Step A built (D-110)**: console pages for new organizations, subscriptions, plans, platform admins and the audit log; awaiting acceptance. **Step B built (D-111)**: Overview (console home) and Reports pages over the new `GET platform/overview` and `GET platform/reports/organizations` (CSV), audit log with the organization events. Waiter areas, step A and step B **accepted (D-112)** and committed. More overview and report data and charts built and accepted (D-113), committed; both commits pushed (D-114). **Step C billing built (D-115 decisions, D-116)**: plan prices, invoices, payments recorded by hand, printable invoice, daily overdue check; schema on the copies only; accepted (D-117), committed and pushed (D-118). **Platform account and security built (D-119, D-120)**: theme, profile, editable settings, authenticator app, password recovery; 4 tables on the copies only; **accepted (D-122)** and committed, not pushed. **Landing page proposed (D-121)**, nothing built.
  9. **B13 backend gap closure:** legacy set aside (D-055); proposal approved (D-056); **built on the copies 2026-12-07 (D-057)**, `docs/reports/B13_GAP_CLOSURE_REPORT.md` (API 118 operations, four additive migrations on the copies only); **accepted (D-058)**; committed `9d065ca` + `0b5bd3e` and pushed (D-059).
- **Still ahead:** F7b offline tables and expenses, then F8 cutover (`docs/reports/REMAINING_WORK_2026-12-17.md`).

### Phase history (short)

- B4 master data `eaee0ca`.
- B5 inventory & purchasing `f41394c`.
- B6 money `cb5918b` (legacy fixes `a097e81`).
- B7 sales `cbc0132` (P-031 `c892fe0`, F7 `7aec28f`): checkout, history, receipt, cancel;
  parity 56/56 steps + 13/13 tables; accepted D-029.
- B8 tables `2791393` (T1–T7 `d3393b6`): areas, tables, tabs; parity 127/127 steps +
  17/17 tables; accepted D-032; pushed 2026-12-07 (D-033).
- B9 reports & dashboard `8e883c9` (F1 `6141520`): 15 reports, CSV/XLSX exports, dashboard;
  parity 24 requests + dashboard; accepted D-037; pushed 2026-12-07 (D-038).

B4–B7 were accepted by the owner and pushed 2026-12-04 (D-030); B8 on 2026-12-07 (D-033); B9 on 2026-12-07 (D-038). Details are in the
checklist and the reports below.

## Where we are

| Item | Status |
|---|---|
| Legacy app | Functions-only PHP, the **only working system**. Served by PHP 8.2.12 (`C:\xampp`, port 80) and also by PHP 8.4.28 (`C:\xamp84`, port 8080) |
| Live database | **`bar_management_db` on MariaDB 10.11.19, 127.0.0.1:3307** (D-024), selected by the project `.env` (only `DB_*`, git-ignored, web-denied). **Start MariaDB 10.11 from `C:\xamp84\xampp-control.exe` after every reboot** (not a Windows service) |
| Fallback database | The copy on MariaDB 10.4.32 (3306): **untouched since the move**; identical to 10.11 at the switch. Rollback = delete `.env` |
| Schema | 31 tables, **76 FKs**; migrations 001, 002, **003 applied** (D-023): `organization_id` NOT NULL + FK on all tenant tables except `audit_logs` (nullable by design; 3 `login_failed` rows); 11 organization-scoped unique keys (global ones stay until 004) |
| Decisions | D-001…D-131 and P-001…P-073 in `DECISIONS.md` (D-019 backend first; D-020 architecture; D-029 B7 accepted; D-030 push; D-031 B8 design approved; D-032 B8 accepted; D-033 B8 pushed; D-034 B9 proposal; D-035 B9 design approved; D-036 B9 built; D-037 B9 accepted; D-038 B9 pushed; D-039 B10 proposal; D-040 B10 design approved; D-041 B10 built; D-042 B10 accepted; D-043 B10 committed, B11 proposal; D-044 B11 design approved; D-045 B11 built; D-046 B11 accepted; D-047 B11 committed, B12 proposal; D-048 B12 approved; D-049 B12 built; D-050 backend accepted; D-051 B10–B12 pushed; D-052 F0 proposal; D-053 F0–F8 assessment; D-054 F0 approved; D-055 legacy set aside, B13 gap proposal; D-056 B13 approved; D-057 B13 built; D-058 B13 accepted; D-059 B13 pushed; D-060 F0 built; D-061 F0 accepted; D-062 F1 proposal; D-063 F1 approved; D-064 F1 built; D-065 F1 accepted; D-066 F0 and F1 pushed; D-067 F2 proposal; D-068 F2 approved; D-069 F2a built; D-070 F2a accepted; D-071 customers only for debtors; D-072 F2a pushed, F2b built; D-073 F2b accepted; D-074 F2b pushed, F3 proposal; D-075 F3 approved; D-076 F3 built; D-077 F3 accepted; D-078 F3 pushed, F4 proposal; D-079 F4 approved; D-080 F4a built; D-081 F4a accepted; D-082 F4a follow-ups; D-083 F4b built; D-084 purchase lines API; D-085 dashboard custom period; D-086 review UI fixes; D-087 F4a and F4b committed; D-088 B9 parity date drift fixed; D-089 F4b accepted; D-090 F4c built; D-091 F4c accepted; D-092 F4c committed, F4a–F4c pushed; D-093 F5 proposal; D-094 F5 approved; D-095 F5 built; D-096 dashboard period bar and more charts) |
| S0 Safety | Done (D-015/D-017): private folders and `.git`/dotfiles → 403; CLI guards; `.gitattributes`; verified backup + restore drill; cross-tenant test rebuilt |
| S1 Tenant correctness | Done (D-018): every tenant insert tagged; about 120 queries scoped; suppliers/purchases/expenses repaired (N7/N8); H4 login check; N5/N6. Report: `docs/migration/S1_TENANT_CORRECTNESS.md`. Committed in `8e816e3` |
| B0 | Done: migration 003 rehearsed and **applied**; MariaDB 10.11 rehearsed and **moved**; new `tests/legacy_reference_test.php` (92 checks) + report fingerprint; test fixes. Report: `docs/reports/B0_PREREQUISITES_REPORT.md` |
| Environment | XAMPP 8.4.28 in `C:\xamp84` (PHP 8.4.28, Apache 8080/8443, MariaDB 10.11.19 on 3307), `C:\composer\composer84.cmd`, Git long paths. Local DB root with empty password (D-016, dev only) |
| Design system | Approved 2026-11-27 (`docs/design/`), not implemented (frontend comes after the backend, D-019) |
| Laravel | **B1 foundation built 2026-12-04** (committed `1766408`, pushed): Laravel 13.45.0 + Sanctum 4.5 in `platform/` (web-denied), `/api/v1/health`, baseline adopting the legacy schema, DB guards; runs only on `umucyo_dev` / `umucyo_laravel_test`. **B1.1 hardening** done the same day (actual-DB guard, server `sql_mode`, `+02:00`, JSON API errors, security headers, throttle, 30-min session, no Tailwind); **27 tests pass, 1 skipped**. Reports: `docs/reports/B1_LARAVEL_FOUNDATION_REPORT.md`, `B1_FINAL_REVIEW_2026-12-04.md`, `B1_1_HARDENING_REPORT.md` |
| Commits | `8e816e3` (S0+S1); `8ada056` (B0); `1766408` (B1 + B1.1); B2 `05d29fc`; B3 `e88d14e`; B4 `eaee0ca`; B5 `f41394c`; B6 `a097e81` + `cb5918b`; B7 `c892fe0` + `cbc0132` + `7aec28f`; B8 `d3393b6` + `2791393`. All pushed (last push 2026-12-07, D-033). No merge, no PR |

## B-phase checklist (verified results only; map: `docs/reports/B2_B12_EXECUTION_MAP.md`)

| Phase | Status | Evidence |
|---|---|---|
| B0 Prerequisites | ✅ done, committed `8ada056` | `B0_PREREQUISITES_REPORT.md` |
| B1 + B1.1 Foundation | ✅ done, committed and pushed `1766408` | 27 passed / 1 skipped; `B1_1_HARDENING_REPORT.md` |
| B2 Models | ✅ done, committed `05d29fc`, pushed | 55 passed / 1 skipped (1 105 assertions); 76/76 FKs, 26/26 enums; schemas unchanged; legacy 92/92; `B2_MODELS_REPORT.md` |
| B3 Identity & tenancy | ✅ done on the copies, committed `e88d14e`, pushed (migrations M1/M2 on `umucyo_laravel_test` + `umucyo_dev` only; real DB at cutover) | 92 passed / 1 skipped; CSRF, cross-tenant, role matrix, platform separation; legacy 92/92; `B3_IDENTITY_TENANCY_REPORT.md` |
| B4 Master data API | ✅ done on the copies, committed `eaee0ca`, pushed (owner: "go to b4"); no DB change | 109 passed / 1 skipped; parity vs real legacy controllers 46/46 steps + 7/7 tables (PHP 8.2 = 8.4); cross-tenant + roles; legacy 92/92, 31/31, 15/15, 36/37 (C5); `B4_MASTER_DATA_REPORT.md` |
| B5 Inventory & purchasing | ✅ done on the copies, **accepted by the owner 2026-12-04**, committed `f41394c`, pushed; no DB change; W8 payments moved to B6 | 125 passed / 1 skipped; parity 48/48 steps + 7/7 tables + supplier history (PHP 8.2 = 8.4); 6,000 cost vectors; cross-tenant + roles; legacy 92/92, 31/31, 15/15, 36/37 (C5); `B5_INVENTORY_PURCHASING_REPORT.md` |
| B6 Money | ✅ built on the copies 2026-12-04 (D-026), **accepted by the owner 2026-12-04**, committed `cb5918b` (legacy fixes `a097e81`), pushed; no DB change; legacy fixes P-019/P-025 | 139 passed / 1 skipped; parity 60/60 steps + 9/9 tables (PHP 8.2 = 8.4); cross-tenant + roles; legacy 92/92, 31/31, 15/15, 38/39 (C5); `B6_MONEY_REPORT.md` |
| B7 Sales | ✅ done on the copies 2026-12-04 (design D-028, P-027…P-031), **accepted by the owner 2026-12-04 ("Accept B7", D-029)**, committed `c892fe0` (legacy fix P-031) + `cbc0132` (B7) + `7aec28f` (legacy fix F7), **pushed 2026-12-04 (D-030)**; no DB change; idempotent checkout through `sync_log.client_id` (P-027) | 153 passed / 2 skipped at acceptance; parity 56/56 steps + 13/13 tables (PHP 8.2 = 8.4); concurrency (4 checkouts with one key → 1 sale; 4 cancels → 1 reversal); 200,000 decimal vectors = legacy PHP 8.2; legacy 92/92, 31/31, 15/15, 41 + C5; `B7_SALES_REPORT.md` |
| B8 Tables | **built and tested on the copies 2026-12-07 (design approved D-031, P-032…P-036); **accepted by the owner 2026-12-07 (D-032)**, committed `d3393b6` (legacy fixes T1–T7) + `2791393` (B8), **pushed 2026-12-07 (D-033)**: 19 endpoints, settle idempotency (P-033), legacy fixes T1–T7 in both apps (P-035); no DB change | 164 passed / 3 skipped; parity 127/127 steps + 17/17 tables (PHP 8.2 = 8.4); concurrency (open, serve, settle, merge) 3 runs; legacy 92/92, 31/31, 15/15, 20/20, 41 + C5; `B8_TABLES_REPORT.md` |
| B9 Reports & dashboard | **Done, accepted (D-037) and pushed (D-038)**: `8e883c9` (legacy F1 `6141520`); 4 endpoints (catalog, report, export, dashboard), 15 reports, streamed CSV and temp-file XLSX, role-filtered dashboard, `CashLedger::summaries()`; parity 24 requests (JSON + CSV) + dashboard; benchmark within targets; Laravel 179 passed / 4 skipped | `B9_REPORTS_DASHBOARD_REPORT.md` |
| B10 Offline sync API | **built and tested on the copies 2026-12-07 (design D-040, P-046…P-051; built D-041), accepted by the owner 2026-12-07 (D-042)**, committed `df6821f` + `e2c4420`, pushed (D-051): 2 endpoints (`sync/data`, `sync/push`) with the legacy contract, one transaction per item, roles per action and snapshot block, legacy fixes Y1–Y3 in both apps; no DB change | Laravel 190 passed / 5 skipped; parity 46 items + 17 tables + snapshots per role (PHP 8.2 = 8.4); concurrency 1/3; legacy 92/92, 31/31, 15/15, 20/20, 30/30, 28/28, 41 + C5; `B10_OFFLINE_SYNC_REPORT.md` |
| B11 Admin & platform | **built 2026-12-07 (D-045), accepted (D-046), committed `a068d3c`, `25892c7`, pushed (D-051)**: users, audit viewer, organization name, per-organization export, SUPER_ADMIN organization operations; legacy fixes K1–K3 (K1 closes C5) | `B11_ADMIN_PLATFORM_DESIGN_PROPOSAL.md`, `B11_ADMIN_PLATFORM_REPORT.md` |
| B12 Backend acceptance | **built 2026-12-07 (D-049), backend accepted (D-050), committed `d305dfb`, pushed (D-051)**: OpenAPI (100 operations), sync rate limit, security tests, full parity run on PHP 8.2 and 8.4, open items O1–O20 | `B12_BACKEND_ACCEPTANCE_PROPOSAL.md`, `B12_BACKEND_ACCEPTANCE_REPORT.md`, `BACKEND_OPEN_ITEMS.md` |
| B13 Backend gap closure | **approved (D-056), built on the copies 2026-12-07 (D-057), accepted (D-058), committed `9d065ca`, pushed (D-059)**: password recovery, own profile/password/theme, platform administrators, plans and subscriptions (user limit), dashboard periods, `card` like bank, POS catalogue; 18 new operations (118); four additive migrations on the copies only | `B13_GAP_CLOSURE_PROPOSAL.md`, `B13_GAP_CLOSURE_REPORT.md` |
| F0 Frontend foundation | **approved (D-054), built 2026-12-08 (D-060), accepted (D-061), not committed**: tokens (light/dark), base and component CSS, Blade layouts, 53 `x-ui.*` components, JS modules, `api.js`, formatting helpers, nonce CSP for HTML, galleries `/_ui` and `/_ui/reference` (P-072, P-073) | `F0_FRONTEND_FOUNDATION_PROPOSAL.md`, `F0_FRONTEND_FOUNDATION_REPORT.md` |

## Test status (latest real runs, 2026-12-07, on isolated `*_test` databases)

| Suite | Result | Notes |
|---|---|---|
| `php artisan test` (PHP 8.4, `umucyo_laravel_test`) | 164 passed, 3 skipped | Skips: the known B1 skip plus the two on-demand concurrency tests (B7, B8); `TablesConcurrencyTest` passed 3 times on demand |
| `legacy_reference_test.php` (PHP 8.2) | 92/92 | Report fingerprint unchanged (only its timestamp; restored) |
| `legacy_tables_fixes_test.php` (PHP 8.2) | 20/20 | T1–T7 |
| `cross_tenant_test.php` | 41 passed + 1 known | C5 whole-DB backup (out of scope until SUPER_ADMIN design) |
| `acceptance.php` | 31/31 | – |
| `console_login_test.php` | 15/15 | – |
| `render.php` | all OK | Incl. the receipt-isolation check |
| `scripts/lint.php` | 139 OK + 1 | Pre-existing parse error in debug script `tests/_test_head3.php` |
| Parity B4–B8 (in the Laravel suite) | all passed | Legacy references written on PHP 8.2; B8 also checked equal on PHP 8.4 |
| `other_feature_test.php` | stale | Steps 3–5 fail because of the test script (S3) |
| Playwright offline suite | not run | Stale `BASE`, needs Node packages |

**Safety note:** `acceptance.php`, `render.php` and `console_login_test.php` have **no
`*_test` guard**, and `.env` now points to the real DB. Always set `DB_DATABASE` to a
`*_test` database (CLAUDE.md §14). Adding guards is proposed in the pre-commit review.

## Open items

1. ~~Commit and push B0~~ – done (`8ada056`, 2026-12-04).
2. Guards for the three unguarded tests (proposal).
3. Off-machine encrypted copy of `C:\umucyo-backups` (only on this laptop).
4. ~~B1: Laravel 13 + Sanctum install in `platform/`~~ – committed and pushed (`1766408`).
   B2–B8 committed and pushed (D-030, D-033).
6. ~~**B5 findings (owner decisions):**~~ decided 2026-12-04 (D-026, P-019…P-026; fixes committed in `a097e81`). two legacy crashes since v2.2: stock adjustment (`stock_controller.php` misses `sale_model.php`) and purchase cancel (`purchase_controller.php` misses `supplier_validator.php`); one-line fixes proposed. PHP 8.4 serves legacy with different float rounding on edge values (keep PHP 8.2 as the legacy writer). Non-cash supplier payments: B6 (confirm).
7. ~~**Before B6:**~~ decided: statement Option A in Laravel (P-026); legacy page fix later. Legacy customer statement defect (`customer_controller.php:96-131` loops
   over the paged result array). Intended behaviour needs an owner decision (B4 report §5).
5. Earlier open items: C5 (SUPER_ADMIN design), migration 004 (drop global unique keys
   after per-organization generators), test-data deletion (D-011), N9 `dev_router.php`,
   S3 test clean-up, dropping isolated `*_test` databases (approval).

## Key documents

- Audit: `docs/architecture/SYSTEM_AUDIT_2026-11-27.md`
- Status audit + backend-first roadmap: `docs/reports/COMPLETE_MIGRATION_STATUS_2026-11-27.md`
- B0: `docs/reports/B0_PREREQUISITES_REPORT.md`, `docs/reports/B0_FINAL_PRECOMMIT_REVIEW.md`
- Architecture: `docs/architecture/` (TARGET_ARCHITECTURE, LARAVEL_PROJECT_STRUCTURE,
  SECURITY_ARCHITECTURE, TENANCY_ARCHITECTURE, BUSINESS_LOGIC_CATALOG)
- Migration: `docs/migration/` (LARAVEL_MIGRATION_PLAN, DATABASE_ADOPTION_PLAN,
  FEATURE_PARITY_MATRIX, DATA_MIGRATION_AND_CLEANUP, ROLLBACK_PLAN, S0/S1 reports)
- Design: `docs/design/`; Operations: `docs/operations/`

## Change log

| Date | Event |
|---|---|
| 2026-11-27 | Configuration, design system (approved), audit and Phase 2 blueprint written |
| 2026-11-27 | XAMPP 8.4.28 installed side by side in `C:\xamp84` and verified |
| 2026-11-27 | S0 done (A1, A2, B, C, D, E); S1 done; committed as `8e816e3`; branch pushed early (D-022) |
| 2026-11-27 | Status audit; backend-first decision (D-019) and architecture (D-020) |
| 2026-11-27 | B0: migration 003 rehearsed, then **applied to the real DB** (D-023); reference test 92/92 |
| 2026-11-27 | Real DB **moved to MariaDB 10.11** (D-024); 10.4 copy kept as fallback |
| 2026-11-28 | B0 reconciliation and pre-commit review |
| 2026-12-04 | B0 committed (`8ada056`) and pushed on owner approval; checkpoint report |
| 2026-12-04 | B1 approved and built: Laravel 13 foundation in `platform/` on DB copies only (uncommitted) |
| 2026-12-04 | B1 final review; B1.1 hardening (owner: "B1.1 before commit"); adoption plan §2 regenerated from the live schema |
| 2026-12-04 | B1 + B1.1 committed (`1766408`) and pushed on approval |
| 2026-12-04 | Checkpoint: B2–B12 execution map; B2 models built and tested; stopped at the B3 boundary |
| 2026-12-04 | B2 committed on owner approval ("Commit B2 (no push)"); not pushed |
| 2026-12-04 | B3 decision preparation (`docs/reports/B3_OWNER_DECISIONS_2026-12-04.md`) |
| 2026-12-04 | B3 decisions approved (D-025); verified backup of `umucyo_dev`; M1/M2 on the copies; B3 built and tested |
| 2026-12-04 | B3 committed on owner approval ("Commit B3 (no push)"); not pushed |
| 2026-12-04 | B4 started ("go to b4"): master data API, legacy-controller parity harness; built and tested, uncommitted |
| 2026-12-04 | B5 built and tested (uncommitted): stock adjustments, purchases save/confirm/cancel, WAC; payments deferred to B6; two legacy crashes found |
| 2026-12-04 | B5 accepted by the owner ("Accept B5") |
| 2026-12-04 | B4 and B5 committed as two commits on owner approval ("Two commits, no push"): `eaee0ca`, `f41394c`; not pushed |
| 2026-12-04 | B6 decisions approved ("Approve as recommended", D-026); legacy fixes P-019/P-025 applied; B6 money built and tested (not committed) |
| 2026-12-04 | B6 accepted by the owner ("Accept B6"), including the M9 difference |
| 2026-12-04 | B6 committed as two commits on owner approval ("Two commits, no push"): legacy fixes `a097e81`, B6 `cb5918b`; not pushed |
| 2026-12-04 | B7 built, accepted ("Accept B7", D-029) and committed (`c892fe0`, `cbc0132`, F7 `7aec28f`) |
| 2026-12-04 | B2–B7 pushed ("Push", D-030); B8 design proposal written |
| 2026-12-04 | B8 design approved ("Approve as recommended", D-031, P-032…P-036); legacy tab fixes T1–T7 and B8 built |
| 2026-12-07 | B8 finished: parity harness (127 steps, 17 tables), concurrency test, full re-runs, report |
| 2026-12-07 | B8 accepted by the owner ("Accept B8", D-032), including U8, U9 and R1 |
| 2026-12-07 | B8 committed as two commits ("Yes, two commits": `d3393b6`, `2791393`) and pushed ("Push now", D-033) |
| 2026-12-07 | B9 legacy inspection and design proposal (D-034); revision 2 after the owner review (renamed `B9_REPORTS_DASHBOARD_DESIGN_REPORT.md`); waiting for final approval |
| 2026-12-07 | B9 design approved ("Approve as recommended", D-035, P-037…P-045); legacy F1 fix applied to 3 queries, regression test 25/25 (13 checks fail on the unfixed queries), legacy suites green; not committed |
| 2026-12-07 | Legacy F1 committed ("Yes, commit F1": `6141520`); B9 built (D-036), accepted ("Accept B9", D-037), committed ("Commit B9": `8e883c9`) and pushed ("Push now", D-038) |
| 2026-12-07 | B10 legacy inspection and design proposal (D-039); approved ("Approve as recommended", D-040); legacy fixes Y1–Y3 and B10 built on the copies (D-041); accepted ("Accept B10", D-042) |
| 2026-12-07 | B10 committed (`df6821f`, `e2c4420`; not pushed); B11 legacy inspection and design proposal (D-043); waiting for approval |
| 2026-12-07 | B11 design approved (D-044); legacy fixes K1–K3 and the B11 API built and tested on the copies (D-045); waiting for acceptance |
| 2026-12-07 | B11 accepted (D-046), including Z1–Z4; not committed |
| 2026-12-07 | B11 committed (`a068d3c`, `25892c7`; not pushed); B12 inspection and proposal (D-047); waiting for approval |
| 2026-12-07 | B12 approved (D-048) and built on the copies (D-049); waiting for acceptance of the backend |
| 2026-12-07 | Laravel backend B1–B12 accepted (D-050); B12 not committed; frontend F0–F8 next |
| 2026-12-07 | B12 committed (`d305dfb`); B10–B12 pushed (`ba73d85..d305dfb`, D-051) |
| 2026-12-07 | F0 frontend foundation: inspection and proposal (D-052); waiting for approval |
| 2026-12-07 | F0–F8 assessment for the owner's master prompt (D-053); F0 proposal revised; waiting for approval |
| 2026-12-07 | F0 approved (D-054), packages installed; legacy set aside and B13 gap-closure proposal (D-055); waiting for approval |
| 2026-12-07 | B13 approved (D-056) and built on the copies (D-057): 18 new operations, four additive migrations (copies only); waiting for acceptance |
| 2026-12-07 | B13 accepted (D-058); not committed; F0 next |
| 2026-12-07 | B13 committed (`9d065ca`, `0b5bd3e`) and pushed (`c6d20e1..0b5bd3e`, D-059); F0 next |
| 2026-12-08 | F0 built (D-060): foundation, galleries `/_ui` and `/_ui/reference` (P-072, P-073); waiting for acceptance; B9 parity test date drift found |
| 2026-12-08 | F0 accepted (D-061); not committed |
| 2026-12-08 | F0 committed (`3d2b397`); F1 proposal (D-062), approved (D-063), built (D-064); waiting for acceptance |
| 2026-12-08 | F1 accepted (D-065); not committed |
| 2026-12-08 | F0 `3d2b397` and F1 `e86f4de` pushed (D-066); F2 next |
| 2026-12-08 | F2 proposal (D-067); waiting for approval |
| 2026-12-08 | F2 approved as recommended (D-068); F2a POS and sales built (D-069); waiting for acceptance |
| 2026-12-08 | F2a accepted (D-070); not committed; F2b next |
| 2026-12-08 | F2a committed `a643661` and pushed; F2b tables and tabs built (D-072); waiting for acceptance |
| 2026-12-08 | F2b accepted (D-073); not committed |
| 2026-12-08 | F2b committed `42d3298` and pushed; F3 dashboard proposal (D-074); waiting for approval |
| 2026-12-08 | F3 approved (D-075) and built (D-076); waiting for acceptance |
| 2026-12-08 | F3 accepted (D-077); not committed |
| 2026-12-08 | F3 committed `332f358` and pushed; F4 proposal (D-078); waiting for approval |
| 2026-12-08 | F4 approved (D-079); F4a products, categories and suppliers built (D-080) and accepted (D-081); F4b inventory and purchases built, row actions (D-083); F4a and F4b committed `d6afd89` (D-087), not pushed |
| 2026-12-08 | F4b accepted (D-089), committed `d3dca50`; F4c cash sessions, expenses, customers and debts built (D-090) and accepted (D-091), committed `381406c`; branch pushed `332f358..381406c` (D-092) |
| 2026-12-08 | F5 reports proposal (D-093), approved (D-094), built (D-095); dashboard period bar and more charts (D-096); real charts: vertical bars and donuts (D-097); **accepted (D-098)**, money chart with legend and narrow columns; committed `53faf0d`, pushed |
| 2026-12-10 | F6 administration pages and the platform console (F6b) built; not committed |
| 2026-12-13 | F6 and F6b reviewed; 8 findings fixed (D-099); **accepted (D-100)**; committed `bf1e0cb`; branch pushed `021e66b..bf1e0cb` (D-101) |
| 2026-12-13 | Waiter role proposal; owner decisions Q1–Q6 (D-102) |
| 2026-12-14 | Waiter role built on the copies (D-102): role, ability split, `GET tables/my-orders`, My orders page, waiter tab page; **accepted (D-103)**; not committed |
| 2026-12-14 | Waiter areas: proposal (D-104), decisions (D-105), built on the copies (D-106): `waiter_assignments`, Floor setup, Take an order, `POST tables/orders`; awaiting acceptance |
| 2026-12-14 | Super admin proposal (D-107): console pages, platform overview and reports, billing options |
| 2026-12-08 | POS asks for a customer only for an unpaid amount (D-071) |
| 2026-12-08 | B9 parity date drift fixed (D-088): fixed fixture dates labelled against the reference day; `ReportsDashboardParityTest` passes |
| 2026-12-15 | Platform console account, settings, authenticator app and password recovery built (D-119, D-120), accepted and committed (D-122), not pushed; landing page proposal (D-121), waiting for decisions |
| 2026-12-15 | Landing page (first version) and self sign-up with the 14-day trial built on the copies (D-123), accepted and committed (D-124), not pushed; `790538d` pushed |
| 2026-12-15 | `041d0ac` pushed; plan for migration 004 (names per bar) written (D-125), waiting for decisions |
| 2026-12-15 | Names per bar (migration 004, D-126) applied to the three copies; live database unchanged |
| 2026-12-15 | Landing page redesigned with a full light and dark theme, Tables and tabs flattened (D-127); Laravel suite with D-126 and D-127: 410 passed, 8 skipped, 0 failed; browser: landing 49/49, tables 49/49 flows and 32/32 sizes and themes; accepted, committed and pushed with D-126 (`85f464f`, `db68306`) |
| 2026-12-15 | Privacy notice and terms of service drafted (`docs/legal/`), not published; demo phone and e-mail given by the owner |
| 2026-12-15 | Pages `/privacy` and `/terms` built (D-128), hidden online until the open points are filled; accepted and committed; suite 414 passed, 8 skipped, 0 failed; browser 86/86 |
| 2026-12-15 | Sign-up asks to accept the terms and records it (D-129), table `terms_acceptances` on the copies only; suite 416 passed, 8 skipped, 0 failed; browser 88/88 and 14/14; accepted and committed |
| 2026-12-15 | New sign-ups confirm their e-mail with a code before the bar is created (D-130), no schema change; needs a mail account online; suite 422 passed, 8 skipped, 0 failed; browser 102/102 and two bars passed; accepted and committed |
| 2026-12-17 | Remaining work checked against Git, the databases and the running app, and documented (`docs/reports/REMAINING_WORK_2026-12-17.md`); not committed |
| 2026-12-17 | Live database backed up (owner: "Yes, back it up") and the backup verified by a restore (31/31 tables equal); on this laptop only |
| 2026-12-17 | Decided (D-131): cutover all at once, offline mode (F7) before the first real use; F7 proposal next |
| 2026-12-17 | F7a offline point of sale built on the copies (D-133), accepted, committed and pushed (D-134) |
| 2026-12-17 | F7b offline tables, waiter orders, tab payments and expenses built on the copies (D-135), waiting for acceptance |
| 2026-12-18 | F7b accepted (D-136), not committed yet |
