---
name: system-audit
description: Read-only, evidence-based audit of Umucyo Bar BSSBMS – repository, Git state and protected files, architecture, routes, database schema and migrations, authentication and roles, tenant isolation, business logic, tests, offline/PWA, current UI, Laravel migration readiness, hosting and risks. Use for the mandatory first audit, or whenever asked to audit, review, assess, inventory or "check the state of" the system before planning a migration, redesign or deployment. It reports; it does not change code.
---

# System audit (read-only)

## Purpose

Produce a trustworthy picture of the current system, separating **verified facts**,
**assumptions** and **unknowns**, so the owner can approve the next steps.

## When to use

- The mandatory first audit (CLAUDE.md §18).
- Before planning a Laravel feature migration, a redesign, a schema change or a deployment.
- When asked whether something is secure, complete, consistent or ready.

## Workflow

1. **Git**: `git branch -vv`, `git status --short`, `git log --oneline -20`, `git diff`, and
   `git diff HEAD --stat`. Confirm the protected files (`.htaccess`, `dev_router.php`,
   `app/Helpers/tenant_context.php`, `app/Middleware/auth.php`,
   `app/Models/stock_model.php`, `app/Models/user_model.php`) match `HEAD` and note any
   local diff.
2. **Architecture**: map `route.php`, the layers in `app/`, `public/`, `database/`,
   `scripts/` and `tests/`. Check `require` paths against real directory case.
3. **Routes and features**: for each controller, list its actions, required roles,
   services called, views rendered and whether it can run offline.
4. **Database** (files read, never executed; live DB only with read-only queries such as
   `SELECT`/`SHOW`/`information_schema`): tables, FKs and `ON DELETE` rules, indexes,
   `organization_id` coverage, `schema_migrations` content, and drift between
   `schema.sql`, the upgrades, the migrations and the live DB.
5. **Auth and roles**: `app/Middleware/auth.php` (session, `sync_login`, CSRF,
   `require_role`), `partials/sidebar.php` role map, password handling, session cookie
   flags.
6. **Multi-tenancy**: run the review procedure from `multi-tenancy-security`. Check the
   `tenant_context.php` helpers against real columns.
7. **Business logic**: spot-check the invariants in `business-logic` (locks,
   transactions, stock never negative, cost freezing, audit).
8. **Offline/PWA**: `sw.js`, `offline.js`, `sync_service.php`, `sync_log` against
   `offline-pwa`.
9. **Tests and CI**: what exists, what runs, what is stale (paths, base URLs, case),
   leftover debug scripts.
10. **UI**: compare the current views and CSS with `docs/design/` (approved), and
    update the observations in `SCREEN_INVENTORY.md` only if asked.
11. **Laravel readiness**: PHP/MariaDB versions against the Laravel 13 requirements, the
    session/auth bridge, the schema baseline approach, and a proposed feature order.
12. **Hosting and cost**: the single-server option, backup storage and monthly cost range
    (marked as estimates).
13. **Risks and rollback**: per finding and per proposed step.

## Project-specific requirements

- The legacy PHP app is the source of truth. Laravel is not installed.
- Known facts to re-verify, never to copy blindly: 31 tables / 62 FKs / 22 tenant tables
  (2026-11-27), local PHP 8.2.12, MariaDB 10.4.32, current branch.
- Rank findings Critical (data loss, cross-tenant leak, money/stock error), High,
  Medium or Low.

## Safety restrictions

- Read-only: no edits to application files and no SQL writes, migrations, package
  installs, server starts that write data, or Git state changes (no reset, checkout,
  clean, stash, commit, push).
- The only file this skill may write is the audit report, in `docs/architecture/`,
  after checking that the filename is new.
- Never print secrets from `.env`. Mention only that the file exists and which keys are
  set.

## Verification

- `git status --short` at the end is identical to the start, apart from the report file.
- Every finding cites `file:line` or the command used, and carries a
  verified/assumed/unknown label.

## Deliverables

- `docs/architecture/SYSTEM_AUDIT_<YYYY-MM-DD>.md`: executive summary, findings table
  (severity, area, evidence, recommendation, status), feature inventory, schema summary,
  test status, UI observations, Laravel migration proposal, hosting/cost, risks and
  rollback, open questions.
- A short chat summary, ending with an explicit request for owner approval before any
  implementation.
