# Project Status – Umucyo Bar BSSBMS

**Updated:** 2026-11-27 · **Branch:** `phase-3-s0-safety` (from `phase-3-saas-modernization` @ `5bdf5ce`; uncommitted)
**Phase:** Phase 2 blueprint approved; **S0 Safety plan awaiting owner approval** (nothing implemented).

## Where we are

| Item | Status |
|---|---|
| Legacy app | Running; functions-only PHP on XAMPP `C:\xampp`. **Actual, re-verified 2026-11-27:** PHP 8.2.12 (CLI and Apache), MariaDB 10.4.32, Apache 2.4.58, Composer 2.9.5. PHP 8.4 / MariaDB 10.11 are the approved **targets**, not yet installed. Multi-tenancy only half applied (audit C1–C6) |
| Decisions | P-001…P-013 approved (D-009) with owner clarifications D-010…D-014 (SUPER_ADMIN-only full backup/restore, classify test data before deletion, XAMPP preferred, global usernames, strict SQL only after review + approval) |
| S0 Safety | Plan approved (D-015). **A1 done** (private folders → 403; owner confirmed the app works). **D done**: verified backup `C:\umucyo-backups\2026-11-27_s0_bar_management_db.sql` (SHA-256 `c05e4d83…51b7`), restore drill into `umucyo_restore_drill` matched all 31 tables (rows and checksums), restore time 3.5 s. **C done**: `.gitattributes` (`*.sql eol=lf`), SQL files LF, migration checksums match, nothing staged. **B done**: CLI-only guard in 15 test/script files (+1 line each; web-like run → 404, CLI unaffected). **A2 done** (approved, D-017): protected `.htaccess` +6 lines; `.git/`, dotfiles, `*.md`, `composer.json` and `dev_router.php` → 403 on ports 80/8080, app unaffected. **Audit C6 is closed locally.** **E done**: the cross-tenant test runs on `umucyo_test` only (rollback, no residue). **S0 complete**, uncommitted. |
| S1 Tenant correctness | **Done** 2026-11-27 (D-018) on branch `phase-3-s1-tenant-correctness`: all tenant inserts tagged; about 120 queries scoped; suppliers, purchases and expenses repaired (N7/N8); H4 login check; N5/N6 fixed. Cross-tenant **36/37** (only C5 backup, out of scope); acceptance 31/31; render 7/7; login 15/15; real DB unchanged. Details: `docs/migration/S1_TENANT_CORRECTNESS.md`. Uncommitted. Next: S2 (migration 003) and S3; decision needed on N9 (`dev_router.php`) The legacy app is also reachable on PHP 8.4 at `http://localhost:8080/umucyo-bar` (same real DB). Plan: `docs/migration/S0_SAFETY_PLAN.md` |
| Environment (stage E) | **Installed and verified** 2026-11-27: XAMPP 8.4.28 in `C:\xamp84` (PHP 8.4.28, Apache 2.4.71 on 8080/8443, MariaDB 10.11.19 on 127.0.0.1:3307), `composer84.cmd`, Git long paths. Details: `ENVIRONMENT_REQUIREMENTS.md` §1.3. Started from the new Control Panel (confirmed by the owner). Local DB login: `root` with an empty password (D-016, dev only). The data move to 10.11 waits for the S0-D backup and S2. The legacy `C:\xampp` and global `PATH` are unchanged |
| Claude Code configuration | `CLAUDE.md` + 9 skills: done (uncommitted) |
| Design system | Approved 2026-11-27 (`docs/design/`), not implemented |
| Read-only audit | Done: `docs/architecture/SYSTEM_AUDIT_2026-11-27.md` |
| Laravel blueprint | Done: architecture, migration, design and operations docs (below) |
| Laravel installed | **No** |
| DB changes | **None** |
| Commits | **None** for this work (owner has not asked) |

## Blueprint documents

- Architecture: `docs/architecture/` – TARGET_ARCHITECTURE, LARAVEL_PROJECT_STRUCTURE,
  SECURITY_ARCHITECTURE, TENANCY_ARCHITECTURE, BUSINESS_LOGIC_CATALOG
- Migration: `docs/migration/` – LARAVEL_MIGRATION_PLAN, DATABASE_ADOPTION_PLAN,
  FEATURE_PARITY_MATRIX, DATA_MIGRATION_AND_CLEANUP, ROLLBACK_PLAN
- Design: `docs/design/SAAS_PRODUCT_DIRECTION.md`
- Operations: `docs/operations/` – TESTING_STRATEGY, DEPLOYMENT_PLAN, ENVIRONMENT_REQUIREMENTS

## Blockers

1. Owner approval of the S0 plan (tasks A–F).
2. PHP 8.2.12 is below Laravel 13's minimum (8.3).
3. Legacy tenant defects (C1–C6) must be fixed before Laravel adoption (P-003).

## Next step (after approval)

Stage **S0 – Safety**: deny web access to private folders, add CLI guards, add
`.gitattributes` for `.sql`, run a verified backup and restore drill, repair
`tests/cross_tenant_test.php`. Each on a branch, with tests and a diff review.

## Change log

| Date | Event |
|---|---|
| 2026-11-27 | Branch `phase-3-saas-modernization` created; configuration, design system (approved), audit and Phase 2 blueprint written |
| 2026-11-27 | XAMPP 8.4.28 installed side by side in `C:\xamp84` and verified (stage E tooling) |
| 2026-11-27 | S0-A1 done (branch `phase-3-s0-safety`). S0-D: backup `2026-11-27_s0_bar_management_db.sql`, drill DB `umucyo_restore_drill`, restore 3.5 s, 0 mismatches. Approved by the owner (S0 plan, D-015) |
