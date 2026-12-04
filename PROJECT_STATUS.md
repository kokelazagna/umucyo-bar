# Project Status – Umucyo Bar BSSBMS

**Updated:** 2026-12-04 · **Branch:** `phase-4-b1-laravel-foundation` @ `cb5918b`
(B1 + B1.1 pushed; B2–B6 committed, not pushed; `master` untouched at `5bdf5ce`)
**Phase:** **B5 inventory & purchasing built, tested and accepted; B4 + B5 committed (`eaee0ca`, `f41394c`), not pushed**.
Parity with the real legacy controllers: 48/48 steps, 7/7 tables, supplier history; WAC equal to
the legacy PHP 8.2 results on 6,000 vectors. Supplier payments (W8) moved to B6. No DB change.
Reports: `docs/reports/B4_MASTER_DATA_REPORT.md`, `docs/reports/B5_INVENTORY_PURCHASING_REPORT.md`.
**B5 accepted by the owner (2026-12-04, "Accept B5").**
**B6 money built, tested and committed (2026-12-04: legacy fixes `a097e81`, B6 `cb5918b`; not pushed)** after D-026 (P-019…P-026): 15 endpoints on `CashLedger`, parity 60/60 steps + 9/9 tables (legacy PHP 8.2 = 8.4), Laravel 139 passed / 1 skip, three small approved legacy fixes. Report: `docs/reports/B6_MONEY_REPORT.md`. **B6 accepted by the owner (2026-12-04, "Accept B6", incl. M9).** **Next:** push decision (O-12); then B7 when approved.
**B7 sales built and tested (2026-12-04, D-028; committed: P-031 `c892fe0`, B7 `cbc0132`; not pushed)**: `/api/v1/sales` checkout/history/receipt/cancel, idempotency through `sync_log.client_id` (no schema change), parity 56/56 steps + 13/13 tables (legacy PHP 8.2 = 8.4), Laravel 153 passed / 2 skipped, legacy receipt fix P-031. Report: `docs/reports/B7_SALES_REPORT.md`. **B7 accepted by the owner (2026-12-04, "Accept B7", D-029).** Legacy F7 (table-bill cancel crash) fixed, not committed yet. **Next:** push decision (O-12); B8 only when approved.

## Where we are

| Item | Status |
|---|---|
| Legacy app | Functions-only PHP, the **only working system**. Served by PHP 8.2.12 (`C:\xampp`, port 80) and also by PHP 8.4.28 (`C:\xamp84`, port 8080) |
| Live database | **`bar_management_db` on MariaDB 10.11.19, 127.0.0.1:3307** (D-024), selected by the project `.env` (only `DB_*`, git-ignored, web-denied). **Start MariaDB 10.11 from `C:\xamp84\xampp-control.exe` after every reboot** (not a Windows service) |
| Fallback database | The copy on MariaDB 10.4.32 (3306): **untouched since the move**; identical to 10.11 at the switch. Rollback = delete `.env` |
| Schema | 31 tables, **76 FKs**; migrations 001, 002, **003 applied** (D-023): `organization_id` NOT NULL + FK on all tenant tables except `audit_logs` (nullable by design; 3 `login_failed` rows); 11 organization-scoped unique keys (global ones stay until 004) |
| Decisions | D-001…D-024 in `DECISIONS.md` (D-019 backend first; D-020 architecture; D-022 push incident; D-023 and D-024 completed) |
| S0 Safety | Done (D-015/D-017): private folders and `.git`/dotfiles → 403; CLI guards; `.gitattributes`; verified backup + restore drill; cross-tenant test rebuilt |
| S1 Tenant correctness | Done (D-018): every tenant insert tagged; about 120 queries scoped; suppliers/purchases/expenses repaired (N7/N8); H4 login check; N5/N6. Report: `docs/migration/S1_TENANT_CORRECTNESS.md`. Committed in `8e816e3` |
| B0 | Done: migration 003 rehearsed and **applied**; MariaDB 10.11 rehearsed and **moved**; new `tests/legacy_reference_test.php` (92 checks) + report fingerprint; test fixes. Report: `docs/reports/B0_PREREQUISITES_REPORT.md` |
| Environment | XAMPP 8.4.28 in `C:\xamp84` (PHP 8.4.28, Apache 8080/8443, MariaDB 10.11.19 on 3307), `C:\composer\composer84.cmd`, Git long paths. Local DB root with empty password (D-016, dev only) |
| Design system | Approved 2026-11-27 (`docs/design/`), not implemented (frontend comes after the backend, D-019) |
| Laravel | **B1 foundation built 2026-12-04** (committed `1766408`, pushed): Laravel 13.45.0 + Sanctum 4.5 in `platform/` (web-denied), `/api/v1/health`, baseline adopting the legacy schema, DB guards; runs only on `umucyo_dev` / `umucyo_laravel_test`. **B1.1 hardening** done the same day (actual-DB guard, server `sql_mode`, `+02:00`, JSON API errors, security headers, throttle, 30-min session, no Tailwind); **27 tests pass, 1 skipped**. Reports: `docs/reports/B1_LARAVEL_FOUNDATION_REPORT.md`, `B1_FINAL_REVIEW_2026-12-04.md`, `B1_1_HARDENING_REPORT.md` |
| Commits | `8e816e3` (S0+S1, pushed early, D-022); `8ada056` (B0, 14 files); `1766408` (B1 + B1.1, 69 files), each committed and pushed 2026-12-04 on approval. No merge, no PR |

## B-phase checklist (verified results only; map: `docs/reports/B2_B12_EXECUTION_MAP.md`)

| Phase | Status | Evidence |
|---|---|---|
| B0 Prerequisites | ✅ done, committed `8ada056` | `B0_PREREQUISITES_REPORT.md` |
| B1 + B1.1 Foundation | ✅ done, committed and pushed `1766408` | 27 passed / 1 skipped; `B1_1_HARDENING_REPORT.md` |
| B2 Models | ✅ done, committed (not pushed) | 55 passed / 1 skipped (1 105 assertions); 76/76 FKs, 26/26 enums; schemas unchanged; legacy 92/92; `B2_MODELS_REPORT.md` |
| B3 Identity & tenancy | ✅ done on the copies, committed (not pushed) (migrations M1/M2 on `umucyo_laravel_test` + `umucyo_dev` only; real DB at cutover) | 92 passed / 1 skipped; CSRF, cross-tenant, role matrix, platform separation; legacy 92/92; `B3_IDENTITY_TENANCY_REPORT.md` |
| B4 Master data API | ✅ done on the copies, committed `eaee0ca` (not pushed) (owner: "go to b4"); no DB change | 109 passed / 1 skipped; parity vs real legacy controllers 46/46 steps + 7/7 tables (PHP 8.2 = 8.4); cross-tenant + roles; legacy 92/92, 31/31, 15/15, 36/37 (C5); `B4_MASTER_DATA_REPORT.md` |
| B5 Inventory & purchasing | ✅ done on the copies, **accepted by the owner 2026-12-04**, committed `f41394c` (not pushed); no DB change; W8 payments moved to B6 | 125 passed / 1 skipped; parity 48/48 steps + 7/7 tables + supplier history (PHP 8.2 = 8.4); 6,000 cost vectors; cross-tenant + roles; legacy 92/92, 31/31, 15/15, 36/37 (C5); `B5_INVENTORY_PURCHASING_REPORT.md` |
| B6 Money | ✅ built on the copies 2026-12-04 (D-026), **accepted by the owner 2026-12-04**, committed `cb5918b` (legacy fixes `a097e81`), not pushed; no DB change; legacy fixes P-019/P-025 | 139 passed / 1 skipped; parity 60/60 steps + 9/9 tables (PHP 8.2 = 8.4); cross-tenant + roles; legacy 92/92, 31/31, 15/15, 38/39 (C5); `B6_MONEY_REPORT.md` |
| B7 Sales | **built and tested 2026-12-04 (D-028), accepted by the owner (D-029); committed `c892fe0` + `cbc0132`, not pushed**: 4 endpoints, idempotent checkout (P-027), parity 56/56 steps + 13/13 tables, concurrency proven, Laravel 153 passed / 2 skipped; legacy fix P-031; legacy finding F7 (table-bill cancel crash) fixed 2026-12-04. Report: `docs/reports/B7_SALES_REPORT.md` | – |
| B8 Tables | not started | – |
| B9 Reports & dashboard | not started | – |
| B10 Offline sync API | not started | – |
| B11 Admin & platform | not started | – |
| B12 Backend acceptance | not started (owner approval) | – |

## Test status (latest real runs, 2026-11-27, on isolated `*_test` databases)

| Suite | PHP 8.2 | PHP 8.4 | Notes |
|---|---|---|---|
| `legacy_reference_test.php` | 92/92 | 92/92 | Report fingerprint identical across 8.2/10.4, 8.2/10.4+003, 8.4/10.11+003 |
| `cross_tenant_test.php` | 36/37 | 36/37 | 1 known failure: C5 whole-DB backup (out of scope until SUPER_ADMIN design) |
| `acceptance.php` | 31/31 | 31/31 | – |
| `console_login_test.php` | 15/15 | 15/15 | – |
| `render.php` | all OK | all OK | Incl. the receipt-isolation check |
| `other_feature_test.php` | stale | – | Steps 1–2 pass; steps 3–5 fail because of the test script (S3) |
| Playwright offline suite | not run | – | Stale `BASE`, needs Node packages |
| `scripts/lint.php` | 125 OK + 1 | – | Pre-existing parse error in debug script `tests/_test_head3.php` |

**Safety note:** `acceptance.php`, `render.php` and `console_login_test.php` have **no
`*_test` guard**, and `.env` now points to the real DB. Always set `DB_DATABASE` to a
`*_test` database (CLAUDE.md §14). Adding guards is proposed in the pre-commit review.

## Open items

1. ~~Commit and push B0~~ – done (`8ada056`, 2026-12-04).
2. Guards for the three unguarded tests (proposal).
3. Off-machine encrypted copy of `C:\umucyo-backups` (only on this laptop).
4. ~~B1: Laravel 13 + Sanctum install in `platform/`~~ – committed and pushed (`1766408`).
   B2–B6 committed (not pushed): `05d29fc`, `e88d14e`, `eaee0ca`, `f41394c`, `a097e81`, `cb5918b`.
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
