# Complete Migration Status – Umucyo Bar – 2026-11-27

**Type:** read-only, evidence-based audit. Nothing was implemented, installed, migrated
or changed in any database.
**Branch:** `phase-3-s1-tenant-correctness` @ `8e816e3` (working tree clean before this
report; this file is the only addition). **Not pushed:** the remote has only `master`
(`5bdf5ce`) and `phase-1-production-readiness`.
Labels: **[V]** verified today by command or code, **[S1]** verified during S1 (same
commit, report `docs/migration/S1_TENANT_CORRECTNESS.md`), **[A]** assumption.

---

## 1. Executive summary

**Actual stage: still entirely legacy PHP. The Laravel migration has not started.** [V]
- `platform/` does not exist. There is no `artisan`, no `vendor/`, no `composer.lock`,
  and no `Illuminate`/Laravel reference in any PHP file (search over the repository).
- What *is* done:
  - planning (audit, architecture, migration, design and operations documents, decisions);
  - the Laravel-ready **environment** (XAMPP 8.4.28 side by side in `C:\xamp84`:
    PHP 8.4.28, MariaDB 10.11.19, Composer launcher);
  - **legacy stabilization stages S0 (safety) and S1 (tenant correctness)**, committed
    as `8e816e3`.
- The legacy app (19 controllers, 15 models, 16 services, 42 views, about 12,300 lines)
  is the only working system.

**Answering the owner's direction:** the backend-first plan (§9) is feasible and safe.
While the Laravel backend is built and tested, users keep using the legacy app, so the
legacy app is the single writer and there are no dual writes. **Before Phase 1 can
start**, a few blockers must be cleared (§8): S2 schema hardening, the API style
decision, Laravel installation approval, and the membership/SUPER_ADMIN model.

## 2. Determination of migration stage

| Option | Verdict | Evidence |
|---|---|---|
| Still entirely legacy PHP | **YES** | No `platform/`; no Laravel files or dependencies [V]; every route is served by `route.php` [V] |
| Partially migrated to Laravel | No | No Laravel module exists |
| Backend migrated, frontend not | No | – |
| Fully migrated | No | – |
| Fully migrated and production-ready | No | – |

## 3. Backend module assessment

Columns: **Legacy** = the current PHP app. **Laravel** = the target backend (all
modules: `NOT STARTED`, because no Laravel code exists [V]). **DB / Routes / Logic /
Tenant / Tests** refer to the legacy implementation, since that is what exists.

| # | Module | Legacy status | Laravel | DB integration | Routes | Business logic | Tenant isolation | Automated tests | Missing / blockers |
|---|---|---|---|---|---|---|---|---|---|
| 1 | Foundation & config | IMPLEMENTED (`route.php`, `app/config`) | NOT STARTED | mysqli single connection | front controller | – | – | lint + path check [V] | Laravel skeleton (needs approval) |
| 2 | DB connection & models | IMPLEMENTED (function models) | NOT STARTED (0 Eloquent models) | 31 tables, 62 FKs [V] | – | – | 14 `organization_id` nullable, no FK [V] | – | S2 migration 003; Laravel baseline |
| 3 | Authentication & sessions | IMPLEMENTED; H4 org check at login added in S1 | NOT STARTED | users/roles | `auth/login`, `auth/logout` (logout also via GET) | password_hash, session regenerate, idle timeout | org active checked at login and every request | **TESTED** (console login 15/15 [S1]) | No throttling (M3); no `secure` cookie flag; logout CSRF |
| 4 | User management | IMPLEMENTED (owner only) | NOT STARTED | users | `user/*` | – | scoped in S1 | cross-tenant `get_all_users` PASS [V] | Invitations; membership (P-006) |
| 5 | Organizations & multi-tenancy | PARTIAL (one org per user; no membership table [V]) | NOT STARTED | organizations, locations | none (no org admin UI) | – | session-based context; reads/writes scoped (S1) | **TESTED** cross-tenant 36/37 [V] | S2 constraints; `organization_user`; switcher |
| 6 | Roles & permissions | IMPLEMENTED (4 fixed roles, `require_role`) | NOT STARTED | roles | per controller | – | per-org user scoping | indirectly (render: cashier blocked from settings [S1]) | Per-membership roles; Policies |
| 7 | Dashboard statistics | IMPLEMENTED | NOT STARTED | sales/products/cash | `dashboard` | today's figures, gross/net | **scoped in S1** | cross-tenant: 3 dashboard checks PASS [V]; render OK [S1] | – |
| 8 | Products | IMPLEMENTED | NOT STARTED | products, product_units | `product/*` | create/update with units | scoped | cross-tenant read checks PASS [V] | Global product code/barcode (S2) |
| 9 | Categories & units | IMPLEMENTED | NOT STARTED | categories, product_units, price history | `category/*`, settings | unit conversion + price history | scoped (S1) | cross-tenant + acceptance (price history) [S1] | Global category name unique (S2) |
| 10 | Suppliers | IMPLEMENTED; **was broken before S1** (N7) | NOT STARTED | suppliers | `supplier/*` | resolve-or-create "Other" | scoped (S1) | HTTP check: new supplier + no duplicate [S1]; find_supplier PASS [V] | Global supplier code (S2) |
| 11 | Customers | IMPLEMENTED | NOT STARTED | customers | `customer/*` | credit limits | scoped; global code sequence (N5) | cross-tenant PASS [V] | Global customer code (S2) |
| 12 | Purchasing | IMPLEMENTED; **was broken before S1** (N7/N8) | NOT STARTED | purchases, purchase_items | `purchase/*` | draft/confirm/cancel/pay, weighted avg | scoped (S1) | HTTP: purchase created (id 7 in test DB) [S1]; no automated confirm/cancel/pay test | Automated purchase workflow tests |
| 13 | Inventory | IMPLEMENTED | NOT STARTED | products | `stock/*` | adjustments, never negative | scoped (S1) | acceptance [S1] | – |
| 14 | Stock movements | IMPLEMENTED | NOT STARTED | stock_movements, stock_adjustments | `stock/adjustments` | balance after each change | tagged + scoped (S1) | acceptance: "exactly one movement", balances [S1]; cross-tenant PASS [V] | – |
| 15 | Weighted-average costing | IMPLEMENTED (`purchase_service.php:95`) | NOT STARTED | products.avg_cost | – | WAC on confirm, reversal on cancel | scoped lock | **not directly tested** | WAC parity tests |
| 16 | POS | IMPLEMENTED | NOT STARTED | sales, sale_items, payments | `pos`, `pos/checkout` (JSON) | stock check, frozen cost, credit, one-time token | tagged + scoped (S1) | **no automated POS checkout test** (other_feature step 6 never reached) | POS checkout tests |
| 17 | Sales & receipts | IMPLEMENTED | NOT STARTED | sales | `sale/*` | cancel with full reversal | scoped (S1) | cross-tenant find/search PASS [V]; cancel not tested | Cancellation tests |
| 18 | Payments | IMPLEMENTED (split payments) | NOT STARTED | payments (no org column; via sale) | – | paid + credit = total | via parent sale | acceptance: two payments, cash only in drawer [S1] | – |
| 19 | Debts & credit | IMPLEMENTED | NOT STARTED | customer_debts, debt_payments | `debt/pay` | oldest-first allocation | tagged + scoped (S1) | **not tested** | Debt allocation tests |
| 20 | Expenses | IMPLEMENTED; **was broken before S1** (N7/N8) | NOT STARTED | expenses, expense_categories | `expense/*` | cash impact | tagged + scoped (S1) | HTTP: expense saved with org [S1]; cross-tenant PASS [V] | Automated expense tests |
| 21 | Cash sessions | IMPLEMENTED | NOT STARTED | cash_sessions, cash_transactions | `cash/*` | expected = opening + in − out; variance note | tagged + scoped (S1) | acceptance cash checks; cross-tenant open-session PASS [V] | Close/variance tests |
| 22 | Tables & tabs | IMPLEMENTED | NOT STARTED | bar_areas, bar_tables, table_sessions, orders, order_items | `table/*` | drafts, serve once, void, settle, transfer, merge | tagged + scoped (S1) | **TESTED** acceptance 31/31 [S1]; cross-tenant area checks PASS [V] | Global area name/table code (S2) |
| 23 | Reports & exports | IMPLEMENTED (14 reports, XLSX/CSV) | NOT STARTED | all | `report/*` | formulas in catalog | **scoped in S1** | cross-tenant: 3 report checks PASS [V]; per-report output not tested | Report parity tests |
| 24 | Audit logs | IMPLEMENTED | NOT STARTED | audit_logs | `user/audit` | – | tagged + scoped (S1); **20 legacy rows with NULL org** [V] | cross-tenant PASS [V] | Backfill in S2 |
| 25 | Backup & restore | IMPLEMENTED (whole DB, owner) | NOT STARTED | all tables | `backup/*` | full dump / DROP+restore | **NOT isolated (C5)** | cross-tenant FAIL [known C5] [V] | **BLOCKED** on SUPER_ADMIN design (D-010) |
| 26 | Offline & sync | IMPLEMENTED (SW, IndexedDB, `sync/data`, `sync/push`, idempotent `client_id`) | NOT STARTED | sync_log | `sync/*` (JSON) | same services as online | snapshot + sync_log scoped/tagged (S1) | snapshot checks PASS [V]; **Playwright offline suite not run** (stale `BASE`) | Re-run the offline suite |
| 27 | Notifications & alerts | NOT STARTED (only low-stock lists on the dashboard/report) [V] | NOT STARTED | – | – | – | – | – | Product decision (gap analysis) |
| 28 | Platform SUPER_ADMIN | NOT STARTED (no code) [V] | NOT STARTED | – | – | – | – | – | D-010 design; required for C5 |
| 29 | Organization settings | PARTIAL (settings page = areas, tables, units/prices; no org profile) [V] | NOT STARTED | – | `settings` | – | scoped (S1) | render OK [S1] | Org profile, currency/locale |
| 30 | API security & validation | PARTIAL: CSRF on all POST (incl. JSON), prepared statements, validators | NOT STARTED | – | 2 JSON endpoints | – | session context | indirect | No rate limiting, no API auth model, no API docs [V] |

**Laravel backend modules: 0 of 30 started.** No legacy module is VERIFIED in the strict
sense (parity-proven and owner-accepted). The **TESTED** ones (automated evidence) are:
authentication, tenant isolation, tables & tabs (with stock movements, payments, cash
and price history inside acceptance), dashboard/report isolation, and screen rendering.

## 4. Frontend assessment

| Area | Legacy frontend (exists) | New Laravel frontend |
|---|---|---|
| Architecture | Plain PHP views (42 files) + `design.css` (template-derived), `layouts/main.php` | **NOT STARTED** (no Blade, no components) |
| Design system | Approved on paper (`docs/design/`, D-003); **not implemented**: 0 `--ub-` tokens, no `prefers-color-scheme` in CSS [V] | NOT STARTED |
| Navigation/sidebar | Role-filtered flat sidebar | NOT STARTED (grouped collapsible planned) |
| Auth screens | Login page (video background) | NOT STARTED |
| Dashboard, POS, inventory, purchasing, sales, customers/suppliers, reports, settings | All exist as legacy screens and render without warnings (render 7/7 [S1]) | NOT STARTED |
| Organization switcher | None (no membership model) | NOT STARTED |
| SUPER_ADMIN dashboard | None | NOT STARTED |
| Responsive / themes / accessibility / motion / states | Partial responsive breakpoints; light only; known contrast failures; no systematic loading/empty/error states | NOT STARTED |

**All screens still depend on legacy PHP.** The frontend is 0% migrated.

## 5. Database assessment (live, read-only) [V]

| Item | Status |
|---|---|
| Tables / FKs | **31 / 62** (61 RESTRICT, 1 SET NULL) |
| `organization_id` | 22 tables; **14 still nullable without FK**, 8 NOT NULL + FK (S2 pending) |
| Organization-scoped unique keys | **1** (`locations`); business keys still globally unique (product/supplier/customer codes, receipt/reference numbers, category/area names, table codes) |
| Migrations | Legacy runner: `20261115_001`, `_002` (002 §4 never applied). **Laravel migrations: none.** Checksums now match (LF) |
| Eloquent coverage | **0 / 31** tables |
| Data | About 1,120 rows. **0 sales, purchases or expenses; 1 open cash session**; test residue (152 "Render Area" areas, tables, sessions and orders) classified, not deleted (D-011); test org `te2` |
| NULL-organization rows | 20 `audit_logs` rows |
| SQL mode | Non-strict (strict only after review, D-014) |
| Backup / rollback | Verified dump `C:\umucyo-backups\2026-11-27_s0_bar_management_db.sql` (SHA-256 OK), restore drill matched 31/31; isolated DBs `umucyo_restore_drill`, `umucyo_test`; unknown-origin `umucyo_bar` untouched |
| Legacy↔Laravel compatibility | Planned (adopt schema, baseline dump after S2); **not started** |
| Main risks | S2 DDL auto-commits (rehearse on a copy); global unique keys block real multi-tenant use; MariaDB 10.4 → 10.11 data move still pending |

## 6. Security assessment

| Control | Status | Evidence |
|---|---|---|
| Web exposure (C6) | **Closed locally** (S0 A1/A2/B) | 403 on private folders, `.git`, dotfiles; CLI guards |
| Tenant isolation (C1–C4) | **Closed in legacy** (S1) | cross-tenant 36/37 [V] |
| Backup/restore (C5) | **OPEN – critical** | Whole-DB export/restore by any org owner; FAIL [V] |
| Schema enforcement (H1/H2) | **OPEN** (S2) | 14 nullable org columns, global uniques [V] |
| SQL injection | Good: prepared statements throughout; tenant ids bound or int-cast | code review |
| CSRF | All POST incl. JSON verified (`route.php:88`); logout via GET (M3) | code |
| Passwords | `password_hash`/`password_verify` | code |
| Session | httponly, SameSite=Lax, regenerate on login, idle timeout; **no `secure` flag** | `auth.php:18-23` |
| Rate limiting | **None** (M3) | grep [V] |
| Authorization | `require_role` per controller; no Policies | code |
| SUPER_ADMIN | **Not implemented** | grep [V] |
| Audit logging | Present, tagged with org since S1; 20 NULL-org rows | DB [V] |
| Offline sync | Idempotent, server-authoritative, org-scoped since S1; **offline suite not re-run** | code + cross-tenant snapshot checks |
| Dev router | `dev_router.php` pretty-URL bug (N9, protected, open) | S1 |
| Local DB | MariaDB 10.4 root without password listening on all interfaces (legacy XAMPP); new 10.11 bound to 127.0.0.1 with empty root password (D-016, dev only) | env report |
| Version disclosure | `ServerTokens Full`, `expose_php=On` (dev XAMPP) | env report |

## 7. Testing evidence

| Suite | Result | When |
|---|---|---|
| `scripts/lint.php` | 125 OK, 1 error (debug script `tests/_test_head3.php`) | [V] today |
| `scripts/verify-case-sensitive-paths.php` | Pass | [V] today |
| `tests/cross_tenant_test.php` (rollback-only, `umucyo_test`) | **36 pass / 1 fail (C5)**; test DB unchanged after the run | [V] today |
| `tests/acceptance.php` | 31/31 | [S1] (not re-run: writes to the test DB) |
| `tests/render.php` | 7/7 screens | [S1] |
| `tests/console_login_test.php` | 15/15 | [S1] |
| `tests/other_feature_test.php` | Steps 1–2 pass; steps 3–5 fail because the test is stale | [S1] |
| Playwright offline suite | **Not run** (stale `BASE`, needs Node packages) | – |
| Laravel tests | **None** (no Laravel) | [V] |
| Not covered at all | POS checkout, sale cancel, purchase confirm/cancel/pay, debt payment, cash close/variance, 14 report outputs, WAC parity | – |

## 8. Remaining work, blockers and approvals

**Completed:**
- the audit and the blueprint;
- the approved design system (on paper);
- the Laravel-ready environment;
- S0 safety: web exposure closed, CLI guards, line endings, **verified backup and
  restore drill**, a reliable cross-tenant test;
- S1 tenant correctness, plus the repaired supplier, purchase and expense modules;
- commit `8e816e3`.

**Partially completed:**
- test data: classified, not cleaned;
- legacy security: C5, H1/H2 and M3 open;
- legacy test coverage: see the gaps in §7.

**Not started:**
- S2 (migration 003), S3 (clean-up);
- the MariaDB 10.11 data move;
- all Laravel work: backend, frontend and tests;
- SUPER_ADMIN, membership, notifications;
- production setup.

**Blocked:**
- backup/restore redesign (C5): needs the SUPER_ADMIN model;
- organization switcher: needs the membership model (P-006 approved, not built);
- the offline suite: needs a test user, the `BASE` fix and Node packages.

**Must be corrected before Laravel implementation continues:**
1. **S2 / migration 003.** The Laravel baseline must adopt the corrected schema: NOT
   NULL + FK on 14 tables, scoped unique keys, the NULL audit rows backfilled.
   Otherwise every Eloquent tenant model sits on unenforced columns.
2. **Push or merge `8e816e3`.** The branch exists only locally.
3. **Add regression tests for the uncovered financial workflows** (§7) on the legacy
   side. They become the **parity reference** that the Laravel backend must match.
4. **Decide N9** (`dev_router.php`), so legacy HTTP tests can run without a temporary
   router.

## 9. Backend-first implementation roadmap (owner direction: mandatory)

This replaces the per-module full-stack order of P-013 (it needs recording as a new
decision). During Phase 1 the Laravel backend is **not user-facing**: the legacy app
remains the single writer, so there are no dual writes.

| Step | Deliverable | Exit criteria (tested) |
|---|---|---|
| B0 Prerequisites | S2 migration 003 on a copy → real DB (approval + fresh backup); move data to MariaDB 10.11 (`C:\xamp84`, port 3307); S3 test hygiene; legacy parity tests for the uncovered workflows | Legacy suites green on 10.11; constraints present |
| B1 Foundation | Laravel 13 in `platform/` (approval: install); `.env` → 3307 `umucyo_dev`/`root`; baseline `schema:dump` marked as run; CI with PHPUnit + MariaDB | `php artisan test` green; legacy unaffected |
| B2 Models | 31 Eloquent models, relationships matching the 62 FKs, decimal casts, `BelongsToOrganization` + global scope + `creating` hook | Model tests: relationships, scope, mass-assignment |
| B3 Identity & tenancy | Auth (legacy hashes valid), `organization_user` membership (P-006), `TenantContext` middleware, Policies, SUPER_ADMIN (D-010), throttling | Auth, tenancy and role-matrix tests |
| B4 Master data API | Categories, units and price history, products, suppliers, customers (Form Requests, Policies, `/api/v1/...`) | Feature + tenancy tests + parity vs legacy |
| B5 Inventory & purchasing | Stock adjustments/movements, purchases (draft/confirm/cancel/pay), WAC | Parity tests: stock, WAC, cancel guard, payment limits |
| B6 Money | Cash sessions/reconciliation, expenses, debts & payments | Parity: expected/variance, allocation order |
| B7 Sales | POS checkout (idempotency), receipts, cancellation, split payments, credit | Parity: stock, frozen cost, credit limit, duplicates |
| B8 Tables | Areas/tables, sessions, rounds, serve, void, settle, transfer, merge | Port of the acceptance scenarios (31 checks) |
| B9 Reports & dashboard | 14 report endpoints + exports, dashboard metrics | Each report equals the legacy output on the same data |
| B10 Offline sync API | `sync/data`, `sync/push` with the same contract and `sync_log` | Duplicate = no-op; legacy queued items accepted |
| B11 Admin & platform | Users/invitations, audit viewer, org settings, per-org export, SUPER_ADMIN backup/restore operations | Role/tenancy tests; C5 closed |
| B12 Backend acceptance | API documentation (OpenAPI), security review, full parity run | **Owner approval of the backend** |

## 10. Frontend roadmap (only after backend approval)

- **F0:** design tokens, base CSS, Blade layouts, the `x-ui.*` component library, both
  themes, an accessibility baseline.
- **F1:** app shell (grouped sidebar, top bar, organization switcher), auth screens.
- **F2:** POS (tablet-first) and tables/tabs.
- **F3:** dashboard.
- **F4:** inventory, purchasing, customers/suppliers, expenses, cash.
- **F5:** reports with print and exports.
- **F6:** admin, settings and the SUPER_ADMIN console.
- **F7:** offline PWA on the new frontend.
- **F8:** per-module cutover (routing switch with legacy fallback), then legacy
  retirement.

Each screen passes the 12 design quality gates, browser review at 320–1920 px, and
WCAG 2.2 AA checks. No screen is built against an endpoint that isn't finished and
tested.

## 11. Progress percentages (method shown; based on verified deliverables)

| Area | % | How calculated |
|---|---|---|
| Legacy stabilization | **≈ 49%** | 4 equal stages: S0 100% (6/6 tasks), S1 95% (all items except deferred C5), S2 0%, S3 0% → (100+95+0+0)/4 |
| Laravel backend | **0%** | 0 of 30 modules; no Laravel code [V] |
| Database migration readiness | **≈ 44%** | 8 deliverables: verified backup + drill ✓, checksum/LF fix ✓, table→model map ✓, test-data classification ½ ✓, migration 003 ✗, scoped uniques ✗, MariaDB 10.11 data move ✗, Laravel baseline ✗ → 3.5/8 |
| Security & multi-tenancy | **≈ 30%** | Half weight: tracked legacy findings, weighted critical 3 / high 2 / medium 1 → closed 23 of 39 points (59%). Half weight: target SaaS controls (membership, Policies, SUPER_ADMIN, throttling, secure cookies, CSP, per-org export, audit completeness): 0 implemented. (59 + 0)/2 |
| Backend automated testing (Laravel) | **0%** | No Laravel tests. (Legacy: 4 suites green, 1 stale, important gaps) |
| New frontend | **0%** | No Blade/components; design approved on paper only |
| Frontend testing | **0%** | – |
| Offline functionality (target) | **0%** of the Laravel port | Legacy offline implemented and tenant-scoped, but the offline suite was not re-run since S1 |
| Production readiness | **≈ 8%** | 1 of 12 deployment-plan items (tested backup/restore procedure); no server, HTTPS, scheduled backups, monitoring or secrets setup |
| **Overall migration programme** | **≈ 11%** | Effort-weighted against the plan's 62–99 developer-days: done ≈ S0+S1 (≈ 6–9 days) + environment (≈ 1–2 days) → ≈ 7–11 days. Planning documents are excluded. **Code migration to Laravel: 0%** |

## 12. Recommended next phase

**B0 – prerequisites for the Laravel backend.** In order:
1. Push/merge `8e816e3`.
2. **S2**: write migration 003, rehearse it on `umucyo_restore_drill`, take a fresh
   backup, then apply it to the real DB (approval).
3. **S3** test hygiene plus **legacy parity tests** for POS checkout, cancellation,
   purchase confirm/cancel/pay, debt payment, cash close and reports.
4. Move the DB to MariaDB 10.11 (approval).

Then **B1**: install Laravel 13 in `platform/`.

## 13. Owner approvals needed before implementation

1. **Record "backend first, then frontend" as a decision** replacing the P-013 order (D-019).
2. **API style:**
   - **Recommendation:** versioned JSON API (`/api/v1`) used by the future Blade/JS
     frontend and by offline sync;
   - session-cookie auth via Laravel Sanctum (first-party; installed with
     `php artisan install:api`, which needs approval);
   - **or** plain web controllers without a public API.
3. **S2 migration 003** (schema change on the real DB, after a fresh verified backup and rehearsal).
4. **Test-data deletion** (D-011: classified rows) and the status of org `te2`.
5. **MariaDB 10.4 → 10.11 data move.**
6. **Laravel 13 installation** in `platform/` (Composer packages).
7. **Membership + SUPER_ADMIN data model** (new tables `organization_user`, platform admin flag/role).
8. **N9 `dev_router.php` fix** (protected file).
9. **Push the branch** (and later merge to `master`).
