# Umucyo Bar – status handoff (for writing the next prompt)

**Date:** 2026-12-04, after B3. Paste this whole file into ChatGPT and ask it to write the
next prompt for Claude Code.

## 1. Project in one paragraph

Umucyo Bar BSSBMS is a bar/restaurant management system: POS, table tabs, stock,
purchases, cash sessions, customer debts, expenses, reports, offline PWA and
multi-organization. It runs in Rwanda (Africa/Kigali, RWF).

The working system is a **legacy functions-only PHP app**. It is being migrated gradually
to **Laravel 13 (PHP 8.4, MariaDB 10.11)** in `platform/`, **backend first** (B0–B12),
then frontend (F0–F8) (D-019).

The legacy app stays the only writer and the fallback. Laravel is **not user-facing** and
runs only on database copies (`umucyo_dev`, `umucyo_laravel_test`). The live database
`bar_management_db` is refused in Laravel code.

## 2. Git state

- Branch `phase-4-b1-laravel-foundation`.
- Commits:
  - `8ada056` B0 (pushed);
  - `1766408` B1 + B1.1 (pushed);
  - `05d29fc` B2 (local, **not pushed**).
- **B3 is committed locally** (not pushed; B2 and B3 are both waiting for push approval).
- `master` is untouched at `5bdf5ce`. No merge, no PR.

## 3. Phase checklist

| Phase | Status |
|---|---|
| B0 prerequisites | Done, committed |
| B1 + B1.1 Laravel foundation | Done, committed and pushed |
| B2 Eloquent models (30, tenant scoping, append-only ledgers, no deletes of financial records) | Done, committed locally, not pushed |
| **B3 Identity & tenancy** | **Done on the copies, committed locally (not pushed).** Report: `docs/reports/B3_IDENTITY_TENANCY_REPORT.md` |
| **B4 Master data API** | **Next.** Not started |
| B5–B12 | Not started |
| F0–F8 frontend | Not allowed before B12 owner acceptance |

### What B3 delivered (owner approved all decisions: D-025, P-014…P-018)

- **Membership:** additive table `organization_user`, backfilled from the legacy
  `users.organization_id`/`role_id` (4 users → 4 memberships on `umucyo_dev`). The command
  `umucyo:reconcile-memberships` keeps it in step during coexistence.
- **SUPER_ADMIN (P-017):** dedicated `platform_admins` table with its own guard `platform`
  and routes `/api/v1/platform/*`. Created only by the operator command
  `umucyo:platform-admin:create`. It is unrelated to organizations and roles.
- **Tenant login (Sanctum session cookie):** `/api/v1/auth/login|logout|me|organization`.
  - username or email; legacy bcrypt hashes; no rehash until cutover;
  - generic errors; 5/min throttle; session regeneration; audit events as in legacy.
- **Middleware `tenant`:** active user, active membership, active organization;
  `TenantContext` taken only from the session.
- **Role matrix:** 20 abilities copied from the legacy `require_role` calls (owner = all),
  as Gates per current membership, plus an ownership trait for Policies.
- **Migrations:** M1/M2 applied **only to the copies**, after a verified backup. The real
  DB is unchanged and receives them only at the approved cutover.
- **Tests:** 92 Laravel tests pass (1 known skip), including:
  - real CSRF checks;
  - cross-tenant;
  - deactivated or suspended → 403;
  - platform vs tenant separation;
  - throttling.

  Legacy suites are unchanged (reference 92/92, acceptance 31/31, login 15/15,
  cross-tenant 36/37 with known C5).

### Pending owner items

- ~~Commit B3~~: done. Push of B2 + B3 still needs approval.
- **Approve the B4 start.**
- Optional clean-up (each needs approval): the restore-check database
  `umucyo_b3_restorecheck_test` and two leftover Laravel `migrations` tables in isolated
  test databases.
- Optional: register MariaDB 10.11 as a Windows service. Today it must be started
  manually after every reboot.

## 4. The next feature: B4 – Master data API

Source: `docs/reports/B2_B12_EXECUTION_MAP.md` B4 card;
`COMPLETE_MIGRATION_STATUS_2026-11-27.md` §9.

- **Scope:** categories, units and price history, products, suppliers and customers as
  `/api/v1/...` endpoints, with Form Requests (mirroring `app/validators/*`), Policies
  (Gate ability + `ChecksOrganization`) and tenant middleware.
- **Workflows:**
  - **W2:** create or update a product together with its selling units in one transaction;
    unique code/barcode; prices ≥ 0.
  - **W3:** unit conversion and price change, written to `product_price_history` with a
    reason and audited.
- **Abilities already defined:**
  - `catalog.manage` (manager, stock_manager): categories, products, suppliers;
  - `customers.manage` (manager, cashier);
  - `customers.toggle` (manager).
- **Database:** no change expected.
  - Global unique keys still exist until migration 004: `products.product_code`/`barcode`
    and others.
  - Code generators must stay compatible with the legacy app.
- **Required tests:**
  - feature tests;
  - tenancy / cross-tenant tests;
  - role tests;
  - **parity vs the legacy app:** the same input gives the same rows (use the legacy
    services on an isolated `*_test` copy as the reference);
  - the legacy suites unchanged.
- **Acceptance:** parity rows Categories, Suppliers, Products & units, Unit conversion &
  price history, and Customers in `docs/migration/FEATURE_PARITY_MATRIX.md`.
- **Expected stopping point:** B4 report, docs updated, stop for review and commit
  approval. B5 (inventory & purchasing, WAC) needs a separate start approval.

The next prompt should:
1. say whether to push B2 + B3;
2. approve the B4 start;
3. ask Claude Code first to read the legacy product/category/supplier/customer
   controllers, services, models and validators;
4. then propose the B4 endpoint list and parity-test plan;
5. then implement and test.

## 5. Rules the next prompt must keep (project rulebook `CLAUDE.md`)

- No commit, push, merge, PR or deployment without explicit owner approval.
- No changes to the live `bar_management_db` and none to the frozen MariaDB 10.4 fallback.
  Migrations are additive and run on the copies only, each with approval plus a verified
  backup. Never `migrate:fresh`, `db:wipe`, `DROP` or `TRUNCATE` of business tables, or
  seeders on real data.
- Tenant context only from the authenticated session, never from request input. Every
  tenant change gets a cross-tenant test.
- Never change business rules or financial calculations silently. Ledgers are append-only;
  financial records are cancelled, never deleted.
- Protected legacy files (`.htaccess`, `dev_router.php`, `app/Helpers/tenant_context.php`,
  `app/Middleware/auth.php`, `app/Models/stock_model.php`, `app/Models/user_model.php`)
  only change with approval.
- No frontend work before B12 backend acceptance.
- Report only real test results. Stop at each phase boundary when an owner decision is
  needed.
- Never expose `.env`, credentials, backups or database dumps.
