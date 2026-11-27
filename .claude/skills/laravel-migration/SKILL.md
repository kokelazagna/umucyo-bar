---
name: laravel-migration
description: Plan and carry out the gradual, feature-by-feature migration of Umucyo Bar BSSBMS from functions-only PHP to Laravel 13 + Eloquent + Blade on PHP 8.3+, keeping the existing database and keeping the legacy app as a fallback. Use when the owner asks to plan, start, continue or review the Laravel migration, set up the Laravel project, or port a specific module (products, purchases, stock, cash, POS, tables, reports, sync…).
---

# Laravel migration (gradual, approval-gated)

## Purpose

Move the application to Laravel without losing data, behaviour, tenant isolation or
offline capability. Each feature is ported, proven equal, then switched, while the
legacy version stays available as a fallback.

## When to use

- Planning the migration or its order.
- Approved infrastructure setup (the Laravel skeleton, the auth bridge, the database
  baseline).
- Porting or switching one feature. Reviewing migration progress.

## Workflow

**Phase 0 – Plan (always first)**
1. Require a completed `system-audit`. Re-check the branch: never work on `master`.
   Create or switch to a dedicated branch first.
2. For the target module, document its routes/actions, roles, validators, service
   functions, SQL and tables, transactions/locks, audit writes, views, JS and offline
   actions in `docs/migration/` (feature status file).
3. Proposed order: read-only screens (reports/lists) → master data (categories,
   suppliers, products/units) → purchases and stock → expenses → customers/debts → cash
   sessions → POS/sales/tables → offline sync last.
4. Obtain owner approval for the plan and for each infrastructure step.

**Phase 1 – Infrastructure (only after approval)**
1. Resolve the platform: PHP 8.3+ locally and on the server, and a supported
   MariaDB/MySQL version. Verify the official Laravel 13 requirements first.
2. Laravel app location and request routing between legacy and Laravel (per-module
   prefix in Nginx/`.htaccess`), agreed with the owner and documented.
3. The database baseline: adopt the existing schema (see `database-safety`). Never
   recreate tables.
4. Auth bridge: the same `users` table and `password_hash` columns, the same roles, and
   a documented session-sharing or re-login strategy.
5. Tenancy: a global scope and a `creating` hook on every tenant model, plus Policies
   (see `multi-tenancy-security`).

**Phase 2 – Per-feature loop**
1. Write characterization tests against the legacy behaviour (inputs → rows, totals,
   stock movements, cash transactions, debts, audit logs).
2. Eloquent models: explicit `$table`, existing column names, `decimal` casts,
   relationships that match existing FKs, and `$fillable` (never `$guarded = []` on
   financial models).
3. Service classes with `DB::transaction()` and `lockForUpdate()` wherever the legacy
   code locks. Form Requests mirror `app/validators`. Policies mirror the role checks.
4. Blade layouts/components follow the approved design system (`saas-product-design`).
   Port the behaviour first, then redesign in a separate change. Keep CSRF and URLs (or
   add redirects).
5. Run the parity tests against both implementations. The results must match.
6. Switch routing for that feature only. Keep the legacy code as the fallback until the
   owner approves its removal.
7. Update `docs/migration/`, the README and CLAUDE.md as needed.

## Project-specific requirements

- Business invariants (`business-logic`) and offline contracts (`sync/data`, `sync/push`,
  `sync_log`) must stay identical.
- The legacy app must keep working against the same database after every step.
- Don't combine a functional port, a visual redesign and a schema change.

## Safety restrictions

- No Laravel/Composer/npm installation and no PHP/DB upgrade without owner approval.
- Never run `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `db:wipe` or seeders
  against real data.
- Never change PKs, IDs, FK rules, money column types or historical rows.
- No commit, push, merge or deployment unless the owner asks.

## Verification

- The legacy lint, path check and CLI tests still pass, and the Laravel tests pass. The
  parity comparison is recorded.
- The cross-tenant tests for the migrated feature pass.
- `git diff` contains only the intended files. Rollback (routing switch back) is tested
  or clearly described.

## Deliverables

- A plan or step summary, files added/changed, the routing switch description and
  rollback steps.
- Test evidence (commands, real output) and the legacy-vs-Laravel parity results.
- An updated feature status in `docs/migration/`, open risks and items not verified.
