# CLAUDE.md – ServeGrid, formerly Umucyo Bar BSSBMS (permanent project rulebook)

These rules apply to every task in this repository. Step-by-step procedures live in
the specialist skills (`.claude/skills/`, table in §19). Use the matching skill instead
of improvising, and don't copy its procedure here.

## 1. Project identity and objectives

**Three names, never mixed (D-142):** **ServeGrid** is the software ("Run Your Hospitality Business Smarter."), **CodeBridge
Academy** the company behind it, **Umucyo Bar** one organization that uses it. The product name comes only from
`platform/config/product.php`; a bar's name only from its organization record, and it leads on every document of that bar.
Technical names (`ub-`, `umucyo_*`, `umucyo:*`, `bssbms_`, `APP_NAME` in an existing `.env`) stay. The old app keeps its name.
**Bar details (D-143, the copies only):** `organization_profiles` holds a bar's contacts, TIN, receipt message and logo (a small PNG from
`LogoImage`); `OrganizationController` is the only writer, `layouts/print` prints them. Invoices of the platform start with `SG`.

The system began as **Umucyo Bar – BSSBMS** (Bar Stock, Sales and Business Management System) runs a
hospitality business: POS and sales, table tabs and served rounds, products, categories
and unit conversions, stock and stock movements, purchases, cash sessions and
reconciliation, customers and debts, expenses, reports and exports, audit logs, backup
and restore, offline POS with sync, and organization-level multi-tenancy. The
deployment context is Rwanda: `APP_TIMEZONE=Africa/Kigali`, `APP_CURRENCY=RWF`.

**Objective:** a secure, reliable, financially accurate, multi-tenant, offline-capable,
premium SaaS platform. Preserve what already works and modernize it carefully. Don't
merely convert PHP into Laravel.

Repository: `https://github.com/kokelazagna/umucyo-bar.git`. Local root:
`C:\xampp\htdocs\umucyo-bar`.

## 2. Existing architecture (current source of truth)

- Plain PHP, **functions only** (no classes, framework, ORM or build step).
  `composer.json` requires PHP ≥ 8.2. The legacy app is served by PHP 8.2.12 (`C:\xampp`,
  port 80) and also works on PHP 8.4.28 (port 8080). Its database is MariaDB 10.11.19
  (see §3, D-024).
- Front controller `route.php` (`?url=module/action`); `.htaccess` rewrites;
  `dev_router.php` for `php -S localhost:8000 -t . dev_router.php`.
- Layers: `app/Controllers` (`handle{Module}Request($action,$data,$conn)`), `app/Models`
  (SQL only through `executeQuery()`, returning `['success','error','data','msg']`),
  `app/Services` (business rules, one transaction per workflow), `app/validators`
  (lowercase on disk), `app/Helpers` (`php_helper`, `app_helper`, `tenant_context`,
  `logger`, `xlsx_helper`), `app/Middleware/auth.php`, `app/Views` (+ `layouts/`, `partials/`).
- Config: `app/config/app.php` (loads `.env`), `app/config/connection.php` (one mysqli `$conn`).
- Front end: `public/assets/{css,js,img,video}`; PWA `public/sw.js`,
  `public/manifest.webmanifest`, `public/assets/js/offline.js` (IndexedDB `bssbms_offline`).
- Database `bar_management_db`: **31 InnoDB tables, 76 foreign keys, 22 tables carrying
  `organization_id`**, all NOT NULL + FK except `audit_logs` (nullable by design for
  platform events). Migration 003 was applied 2026-11-27 (D-023); the README's
  "21 tables / 38 FKs" is outdated. SQL sources: `database/schema.sql`, `seed.sql`,
  `upgrade-v2.1.sql`, `upgrade-v2.2-offline.sql`, and `database/migrations/` 001–003
  (recorded in `schema_migrations`, applied by `scripts/migrate.php`). Never put rollback
  or check scripts in `database/migrations/`; they live in `database/migrations_pending/`.
- Paths are case-sensitive on Linux; `scripts/verify-case-sensitive-paths.php` must pass.

**Laravel 13 foundation (B1 `1766408`) + B2 models (`05d29fc`, pushed) + B3 identity &
tenancy (`e88d14e`, pushed):** `platform/` holds the skeleton, Sanctum, the schema baseline,
DB safety guards, 32 Eloquent models with tenant scoping and ledger guards, session login
(`/api/v1/auth/*`), membership (`organization_user`), tenant middleware, the role matrix and the
dedicated SUPER_ADMIN guard (`platform_admins`, P-017). It runs **only** on the copies
`umucyo_dev` / `umucyo_laravel_test` (3307; the B3 tables exist only there), is web-denied
(`platform/.htaccess`). **B4 (committed `eaee0ca`, pushed)** adds the master data API:
categories, products and units, unit conversion and price history, suppliers, customers.
**B5 (committed `f41394c`, pushed)** adds stock adjustments/movements and purchases
(save, confirm, cancel; `Money`, `CostingService`, `StockLedger`). **B6 (committed `cb5918b`, legacy fixes `a097e81`, pushed)**
adds the money API: cash sessions via `CashLedger` (the only `cash_transactions` writer), deposits,
withdrawals, expenses, debt payments + statement, supplier payments. **B7 (committed `cbc0132`, legacy fix
`c892fe0`, F7 `7aec28f`; B2–B7 pushed 2026-12-04)** adds sales: idempotent POS checkout (`client_id` in `sync_log`, P-027), history, receipt,
cancel. **B8 (committed `2791393`, legacy fixes T1–T7 `d3393b6`; accepted D-032; pushed 2026-12-07, D-033)** adds areas, tables and table tabs
(open, draft rounds, serve, settle with a required `client_id` (P-033), close, void, transfer, merge) plus the
legacy tab fixes T1–T7 (P-035). **B9 (`8e883c9`, legacy fix F1 `6141520`; pushed, D-038)** adds 15 reports, CSV/XLSX
exports and the dashboard. **B10 (`e2c4420`, legacy fixes Y1–Y3 `df6821f`)** adds offline `sync/data` and `sync/push` with
the legacy contract. **B11 (`25892c7`, legacy fixes K1–K3 `a068d3c`, which close C5)** adds users, the audit viewer, the
organization name, the per-organization export and the SUPER_ADMIN organization API. B10–B12 are pushed (D-051).
**B12 (backend acceptance)** documents the `/api/v1` routes in `docs/api/openapi.json`. **B13 (gap closure, accepted D-058, `9d065ca`, pushed D-059)** adds password recovery, own profile and theme, platform admins, plans and subscriptions, dashboard periods, `card` (like bank) and the POS catalogue: 118 routes; its four migrations exist only on the copies. **F0 (frontend foundation, accepted D-061, `3d2b397`, pushed D-066)** adds tokens, `x-ui.*` Blade components, layouts, JS modules and the local-only galleries `/_ui` and `/_ui/reference`. **F1 (shell and authentication, accepted D-065, `e86f4de`, pushed D-066)** adds sign-in, password recovery, the role-based shell (`config/navigation.php`, unbuilt modules shown as "Soon"), home placeholder, profile and error pages. **F2a (accepted D-070, `a643661`, pushed D-072)** adds the POS (`/pos`), sales history, sale detail with cancel and the receipt; pages are named `web.*`. **F2b (accepted D-073, `42d3298`, pushed D-074)** adds the floor (`/tables`) and table tabs (`/tables/tabs/{id}`), sharing the POS modules `lib/{catalogue,payment-panel,cash-session}.js`. **F3 (accepted D-077, `332f358`, pushed D-078)** replaces the F1 home at `/` with the per-role dashboard. **F4a (accepted D-081, committed `d6afd89`, pushed D-092)** adds products (with selling units, conversion and history), categories and suppliers (`web.products.*`, `web.suppliers.*`), the shared list helper `lib/list-page.js` with rows per page and bulk deactivate/activate (never delete). **F4b (accepted D-089, committed `d6afd89` with F4a, pushed D-092)** adds inventory (`web.inventory.*`: stock with adjustments, movements, adjustments) and purchases (`web.purchases.*`: list, new, purchase page with confirm, pay, cancel) and an Actions column (`partials/row-actions`: view, edit, deactivate/activate) on the lists; D-084 (approved API addition) adds the purchase lines to `GET purchases`; D-085 adds `period=custom&from&to` to `GET dashboard`; D-086 covers the review UI fixes (floor redesign, customer only on credit, purchase payment state). **F4c (accepted D-091, `381406c`, pushed D-092)** adds cash sessions (`web.cash.*`: current session, open, deposit/withdrawal, close with counted/expected/difference, history, session page), expenses (`web.expenses.index`, "Other" category through the existing API) and customers and debts (`web.customers.*`: list, customer page with debts, payments and record payment, printable statement), with `lib/action-form.js` (lost answer → lock and reload) and `lib/cash-drawer.js`; no API or schema change. **F5 (built D-095–D-097, accepted D-098, `53faf0d`, pushed)** adds reports (`web.reports.*`: library, report page with period bar, summary, paged table with the API's totals, charts, Excel/CSV, print view up to 5,000 rows) and gives the dashboard the same period bar and more charts (`lib/periods.js`, `lib/bar-chart.js`: vertical bars and donuts, D-097); no API or schema change.
**F6 (built 2026-12-10, review fixes D-099, accepted D-100, `bf1e0cb`, pushed D-101)** adds the administration pages (`web.admin.users.*`,
`web.admin.audit`, `web.admin.organization`, `web.admin.export`): users list and form, the audit
viewer, the organization with its read-only plan, and the data export; no API or schema change.
The four Administration pages share no sub-navigation (owner request, 2026-12-10).
**F6b (built 2026-12-10, first labelled F7, review fixes D-099, accepted D-100, `bf1e0cb`, pushed D-101)** adds the platform console on the separate `platform`
guard (`web.platform.login`, `web.platform.organizations`, `web.platform.organizations.show`):
platform sign-in, the organizations table (live search, status, paging, suspend/activate) and an
organization page with its owners, over the accepted B11 `/api/v1/platform/*` API. D-099 adds an approved free-text `q` to `GET audit-logs`,
`GET cash/sessions/{id}` and `GET stock/movements`; no schema change.
**Waiter role (D-102, built 2026-12-14 on the copies, accepted D-103, committed with D-112)** adds the role `waiter`
(table orders only: `tables.order`, `tables.catalogue`; settle and close stay `tables.serve`), `GET tables/my-orders`
and the page `web.tables.my-orders`; new app only, the live database gets the role at the tables cutover.
**Waiter areas (D-105, built D-106 on the copies, accepted D-112, committed)** adds `waiter_assignments` (area or single table per waiter),
Floor setup `web.tables.setup` (`settings.manage`), Take an order `web.tables.order` (products first, `POST tables/orders`), and
limits a member without `tables.serve` to their own tables everywhere (floor, tabs, orders, sync).
**Super admin (D-107 proposal, D-108 decisions, D-109 prices, step A built D-110, step B built D-111, accepted D-112, committed)** adds console pages
`web.platform.plans`, `.admins`, `.audit`, a New organization dialog and a subscription card (step A, existing API), and
`web.platform.overview` (console home) and `.reports` over `GET platform/overview` and `platform/reports/organizations` (step B).
**Billing (step C, D-115, built D-116 on the copies, accepted D-117, `b7e461d`, pushed D-118)** adds hand-kept billing records: plan prices,
`platform_invoices`, `_lines`, `_payments` (`PlatformBilling` is the only writer; void, never delete), `web.platform.billing*` and the
daily `umucyo:billing:mark-overdue`. No money passes through the app, no VAT, and only Suspend blocks access.
**Platform account and security (D-119, D-120, built 2026-12-15 on the copies, accepted D-122, committed)** adds `web.platform.profile`, `.settings`
(`PlatformSettings` over `config/billing.php`), `.password.request` and `.password.reset`, the theme menu, an optional authenticator app with backup codes
(`SecondFactor` is the only writer; asked at sign-in and at a password reset) and `umucyo:platform-admin:recover`. Pushed as `790538d`.
**Landing page and self sign-up (D-123, built 2026-12-15 on the copies, accepted D-124, committed)** adds the public page at `/` for guests
(`ShowLandingPage`, `landing/index`, own `landing.css`/`landing.js`, pictures from `tests/Browser/landing-shots.mjs`) and
`/register` over `POST auth/register` (`CreateOrganization`, 14-day trial); `config/landing.php` keeps both off outside local. Public
sign-up waits for e-mail verification, a demo contact and privacy texts (O36–O38). Every claim on the page must be true of the app today.
**Legal texts (D-128, D-129, 2026-12-15):** `/privacy` and `/terms` come from `platform/resources/legal/*.md` (`LegalText`); a text with [open points]
is hidden online and keeps self sign-up closed. Sign-up records the acceptance in `terms_acceptances` (append-only, the copies only).
**Sign-up e-mail code (D-130, 2026-12-15):** the bar is created only after the code (`PendingSignUp`, in the session, never in the database); no mail server, no sign-up online.
**Look (D-127, 2026-12-15):** the landing page follows one theme at a time (light default, dark complete, the app's switch) with pictures in both; the floor is flat. No decorative gradients, coloured card edges or tinted icon boxes anywhere.
**Names per bar (migration 004, D-126, 2026-12-15, the copies only)**: categories, expense categories, areas, table codes and barcodes are
unique inside one organization; `FloorController::saveTable` keeps table codes unique per bar (the index is per area). Live: at the cutover.
**Offline POS (F7a, D-131–D-134, built 2026-12-17 on the copies, accepted, committed and pushed)**: `resources/js/offline/{sw,store,index}.js`; the build writes `public/sw.js`
(git-ignored). Offline payments are cash and Mobile Money only; a queued action keeps one key for life and is sent only while its maker is signed in to the
same bar. Never cache API answers; an IndexedDB upgrade keeps the queue.
**Offline tables and expenses (F7b, D-135, built 2026-12-17 on the copies, accepted D-136, not committed yet)**: `/tables`, `/tables/tabs/{id}`, `/tables/order` and `/expenses` work offline
(`offline/floor.js`; the tab shell is `/tables/tabs`). A round is one `table_order`: it names its tab and the draft lines it replaces (`PlaceTableOrder`), never another bill.
Never assume more exists. See
`docs/reports/B2_B12_EXECUTION_MAP.md`, `B4_MASTER_DATA_REPORT.md`, `B5_INVENTORY_PURCHASING_REPORT.md`,
`B6_MONEY_REPORT.md`, `B7_SALES_REPORT.md`, `B8_TABLES_REPORT.md`, `B9_REPORTS_DASHBOARD_REPORT.md`,
`B10_OFFLINE_SYNC_REPORT.md`, `B11_ADMIN_PLATFORM_REPORT.md`, `B12_BACKEND_ACCEPTANCE_REPORT.md`, `BACKEND_OPEN_ITEMS.md`.

## 3. Approved target architecture

- **Laravel 13** (subject to verified compatibility), **PHP 8.3+**, Eloquent, Blade,
  HTML/CSS/vanilla JavaScript, the existing MySQL/MariaDB database, the existing PWA,
  service worker and IndexedDB, and Laravel migrations that **adopt** the existing schema.
- **Approved versions (2026-11-27, `DECISIONS.md` P-001/P-002):** Laravel 13.x, PHP 8.4,
  MariaDB 10.11 LTS. **Installed side by side 2026-11-27 in `C:\xamp84`** (single "p"):
  PHP 8.4.28 `C:\xamp84\php\php.exe`, Apache on 8080/8443, MariaDB 10.11.19 on
  127.0.0.1:3307. Use `C:\composer\composer84.cmd` for Laravel work.
- **Since 2026-11-27 (D-024) the live `bar_management_db` is on MariaDB 10.11 (3307).**
  The project `.env` (git-ignored, web-denied) sets only `DB_*` → `127.0.0.1:3307`. Both
  the legacy Apache (PHP 8.2, port 80) and the new one (PHP 8.4, port 8080) use it.
  **MariaDB 10.11 is not a Windows service:** start it from `C:\xamp84\xampp-control.exe`
  after every reboot, or the app answers "Service temporarily unavailable". The copy on
  the old MariaDB 10.4 (3306) is a **frozen fallback**: never edit it; rollback =
  delete `.env`.
- The approved plan is **backend first, then frontend** (D-019): B0 prerequisites (done:
  S0, S1, migration 003, MariaDB 10.11, legacy reference tests), then B1–B12 (Laravel
  backend, each module parity-tested), owner acceptance of the backend, and only then the
  frontend F0–F8. Roadmap: `docs/reports/COMPLETE_MIGRATION_STATUS_2026-11-27.md` §9–10;
  architecture: D-020 (`/api/v1`, Sanctum session cookies, `organization_user`,
  SUPER_ADMIN model).
- Hosting: the cheapest practical architecture, one Linux server first (§15).

## 4. Gradual migration rules

1. The legacy app stays authoritative and remains the **fallback** for every feature until
   that feature's Laravel version is approved, built, proven equal (parity tests) and
   accepted by the owner.
2. Migrate **one feature/module at a time**, in an approved order. No big-bang rewrite.
3. Both apps share the same database during the transition. The database stays
   compatible with the legacy app at every step.
4. Each step is small, reversible (routing can switch back) and documented in
   `docs/migration/`.
5. Don't mix a functional port, a visual redesign and a schema change in one change.
6. Follow the `laravel-migration` skill.

## 5. Git protection rules

- **Branching:** before editing files, migrations or configuration for a feature or
  migration step, create or switch to a dedicated branch (never work directly on
  `master`). The current working branch for this modernization is
  `phase-3-saas-modernization` (created from `master` at `5bdf5ce`). Use
  `phase-N-<topic>` or `feature/<topic>` for further branches.
- **Protected files:** `.htaccess`, `dev_router.php`, `app/Helpers/tenant_context.php`,
  `app/Middleware/auth.php`, `app/Models/stock_model.php`, `app/Models/user_model.php`.
  They carried local security/tenant/router fixes and are now committed in `5bdf5ce`.
  Never revert, overwrite or replace them with older versions. Change them only for an
  approved task, and review the diff. Approved changes so far: `.htaccess` received the
  S0-A2 deny block on 2026-11-27 (`DECISIONS.md` D-017).
- Never run `git reset --hard`, `git clean`, `git checkout -- <path>`/`git restore` on
  others' work, automatic `git stash`, force-push, rebase/amend of shared history, or
  branch deletion. Never discard uncommitted changes.
- **Commit, push, merge, tag or open PRs only when the owner explicitly asks.**
- Never commit `.env`, credentials, real database dumps (`database/backup/*`), logs or
  exports.

## 6. Database and data-preservation rules

- Existing records, primary keys, IDs, foreign keys (`ON DELETE RESTRICT`, except
  `audit_logs.user_id SET NULL`), tenant indexes, financial history and audit records
  must be preserved.
- **Never:** `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `db:wipe`, `DROP`/`TRUNCATE`
  of business tables, deleting historical records, replacing the existing database, or
  running seeders against real data.
- Schema changes are additive, in new immutable migration files. Applied migrations are
  never edited (checksums are enforced in `schema_migrations`). Laravel migrations use a
  **baseline** that adopts the existing tables; they never recreate them.
- Any schema change, data fix, migration run or restore requires explicit owner approval
  **and** a verified backup. Production migrations require separate approval.
- Follow the `database-safety` skill.

## 7. Multi-tenancy security

- The organization context comes **only** from the authenticated server session
  (`current_organization_id()`, re-read by `sync_login()`; Laravel: the authenticated
  user). It never comes from request input, URLs, hidden fields or offline payloads.
- The user must be an active member of an active organization. Suspended organizations
  and users get 403.
- Every query on a tenant-owned table is scoped by `organization_id`: reads, writes,
  joins, row locks, reports, exports, backups, jobs, scheduled tasks and offline sync.
  Inserts take `organization_id` from the context.
- Uniqueness is per organization. Relationships never cross organizations.
- Every tenant-related change needs a cross-tenant test (`tests/cross_tenant_test.php`).
- Follow the `multi-tenancy-security` skill.

## 8. Authentication and authorization

- Passwords use `password_hash`/`password_verify`. Sessions are regenerated on login and
  re-checked on every request (deactivated users are logged out). CSRF protects every
  state-changing request. The session lifetime is `APP_SESSION_LIFETIME`.
- Roles: `owner` (full access), `manager`, `cashier`, `stock_manager`. Every action is
  checked server side (`require_role`/`has_role`; Laravel: Policies/Gates). Hiding a
  button is never authorization.
- Default seed passwords (`Admin@123`) are for local development only.
- Never weaken authentication, CSRF, session or role checks without owner approval.

## 9. Financial and stock business invariants

- Stock is held in the **base unit**. `product_units.conversion_factor` converts packs
  and crates. Stock never goes below zero.
- Every stock change writes `stock_movements` with the resulting balance.
- `sale_items.unit_cost` freezes the **weighted-average cost** at sale time. History is
  never recalculated.
- Payments may be split. Discounts are never negative. Credit flows
  `sales.credit_amount` → `customer_debts` → `debt_payments`, within customer limits.
- Cash operations require an open `cash_sessions` row. Every movement is a
  `cash_transactions` row, and closing reconciles counted against expected.
- Purchases: draft → confirmed (stock in) → cancellation reverses. Records are cancelled,
  never deleted. Sensitive operations are written to `audit_logs`.
- One workflow = one DB transaction with `FOR UPDATE` locks. Duplicate submissions must
  never create duplicate financial records.
- Never silently change a business rule or calculation. Follow the `business-logic` skill.

## 10. Offline / PWA compatibility

- Keep the service worker served from the app root, with the caches versioned (`VERSION`).
  Keep IndexedDB queued items working across upgrades.
- Offline-capable workflows: POS sales (cash/Mobile Money, walk-in), table rounds and tab
  payments, and expenses. Every queued action has a unique `client_id`;
  `sync_log.client_id` stays UNIQUE, so retries never duplicate anything.
- **The server stays authoritative.** It re-validates session, CSRF, role, organization,
  stock, prices and cash session with the same business functions as online.
- Expired sessions recover through re-login without losing the queue. Logout clears the
  offline data. No passwords are stored offline.
- `sync/data` and `sync/push` keep compatible contracts during the Laravel migration.
  Follow the `offline-pwa` skill.

## 11. Premium SaaS product requirements (mandatory)

ServeGrid must look and behave like a premium commercial B2B SaaS product for
hospitality businesses (bars, restaurants, hotels, lounges, multi-outlet groups). It must
never look like a school project, a generic admin template, a set of unrelated pages,
an unfinished internal tool or an auto-generated AI dashboard.

- The source of truth is `docs/design/` (`DESIGN_SYSTEM`, `BRAND_GUIDELINES`,
  `COMPONENT_LIBRARY`, `UX_STANDARDS`, `ACCESSIBILITY_STANDARDS`, `SCREEN_INVENTORY`).
  The design direction was **approved by the owner on 2026-11-27**: keep violet,
  self-hosted Inter, 14 px base, grouped collapsible sidebar plus top bar, a full dark
  theme with light as the default, and retire the template-derived look. Changing a
  brand decision needs new approval.
- Use tokens and shared (Blade) components only; no one-off styling.
- Priority interfaces: POS (highest), dashboard, inventory, reports, administration.
- Only real, verified metrics. Never invent financial figures, billing or subscription
  features.
- **Future SaaS readiness:** design and build so that organization profiles and branding,
  approved multiple branches (`locations` exists), staff and permissions, guided
  onboarding, usage/subscription readiness, notifications, global search, help, reliable
  audit history and secure backups/exports can be added. Don't implement subscription
  billing, payment processing or other new commercial features without product approval.
- Follow the `saas-product-design` skill. A screen is accepted only after it passes its
  quality gates and a visual review in a real browser.

## 12. Responsive design and accessibility

- Every screen works at **320, 375, 390, 768, 1024, 1280, 1440 and 1920 px** with no
  unintended horizontal overflow (only data tables may scroll in their own container).
  POS must excel on tablets and touch screens.
- Target **WCAG 2.2 AA** where practical: keyboard access, visible focus, semantic HTML,
  labels, accessible errors, sufficient contrast, ≥ 44 px touch targets, and no
  colour-only meaning.
- Respect `prefers-reduced-motion` and `prefers-color-scheme`.

## 13. Performance requirements

- Lightweight CSS/JS. No heavy frontend frameworks or unnecessary dependencies. No
  layout shift, excessive animation or 3D.
- Server-rendered Blade/PHP pages. Self-hosted assets that offline mode needs.
  Lazy-loaded nonessential media.
- POS interactions stay instant on cached data. Queries are indexed and paginated.
  No N+1 queries in Eloquent.

## 14. Testing and acceptance requirements

**WARNING (since D-024): the project `.env` points to the REAL database.** CLI tests read
the database from the environment first and then `.env`, so **always** set a `*_test`
database in the environment. Every CLI test refuses a database whose name does not end in
`_test` (`acceptance.php`, `render.php` and `console_login_test.php` through
`tests/require_test_database.php` since 2026-12-18, D-140).

```powershell
$env:DB_HOST='127.0.0.1'; $env:DB_PORT='3307'; $env:DB_DATABASE='umucyo_live1011_test'
C:\xampp\php\php.exe scripts\lint.php
C:\xampp\php\php.exe scripts\verify-case-sensitive-paths.php
C:\xampp\php\php.exe tests\cross_tenant_test.php
C:\xampp\php\php.exe tests\legacy_reference_test.php
C:\xampp\php\php.exe tests\console_login_test.php
C:\xampp\php\php.exe tests\acceptance.php
C:\xampp\php\php.exe tests\render.php
```

Use a test database restored from a recent dump (e.g. `umucyo_live1011_test` on 3307).
`tests/legacy_reference_test.php` (92 checks) plus `tests/reference/legacy_report_fingerprint.json`
are the **parity reference** for the Laravel backend. `tests/other_feature_test.php` needs a
`php -S` server started with the same `DB_*` environment, and is stale (S3).

- The login test file is `console_login_test.php` (lowercase on disk).
- `tests/browser/offline.spec.js` is a Node script (`node offline.spec.js` after
  `npm install playwright mysql2`), not a `@playwright/test` file. Its `BASE` URL still
  points to `/bssbms3modn`.
- CI (`.github/workflows/quality.yml`) runs only path checks and lint.

Acceptance for any change: the relevant existing tests still pass. New behaviour has
tests (Laravel feature/integration, security, cross-tenant, financial parity, browser,
responsive and accessibility as applicable). **Report real results only.** Mark each
test passed, failed or not run, with the reason. Follow the `testing-qa` skill.

## 15. Deployment and cost requirements

- Start with the cheapest reliable setup: **one Linux server** with Nginx, PHP-FPM,
  MySQL/MariaDB, HTTPS (Let's Encrypt), cron (Laravel scheduler, backups) and
  **encrypted off-server backups** with a tested restore.
- Deployments have a rollback plan and a post-deploy verification. **Production
  deployment and production migrations require explicit owner approval and are run by
  the owner**; never deploy from this environment.
- Never expose credentials or secrets: not in the repo, in chat or in logs.
- Follow the `deployment` skill.

## 16. Documentation standards

- `docs/architecture/` covers the system architecture and decisions (ADRs).
  `docs/migration/` covers the Laravel migration plan, feature status and parity
  evidence. `docs/design/` is the design system. `docs/operations/` covers deployment,
  backup/restore, runbooks and monitoring. Plus the existing `README.md`, `docs/*.md`,
  `database/ERD.md` and `database/migrations/README.md`.
- Update the affected documentation in the same change as behaviour, schema, routes,
  commands, structure or design. Inspect before creating docs and never overwrite
  existing documentation blindly.
- Separate verified facts from assumptions and unknowns. Date every audit and decision.
- Keep this file short: permanent rules here, procedures in skills.

## 17. Owner approval requirements

Explicit owner approval is required before:
- installing Laravel, Composer/npm packages or upgrading PHP/MariaDB;
- any schema change, migration run, data fix, import, backup restore or seeding;
- changing business rules, financial calculations, tenant access, authentication or
  roles;
- brand and major visual decisions, or switching a feature from legacy to Laravel;
- commit, push, merge, PR, tag, deployment or production changes;
- new commercial features (billing, subscriptions, payments).

**Working method for substantial tasks:** inspect → understand → document → plan →
explain risks → obtain approval → implement one small change → test → review the Git
diff → update docs → report the results.

## 18. Mandatory read-only first audit

Before any implementation, run a **read-only system audit** (`system-audit` skill)
covering: Git state and the protected files, architecture, routes and features,
database schema and migrations, authentication and roles, multi-tenancy, financial logic,
offline/PWA, existing tests, the current visual interface and design opportunities, a
Laravel migration plan, hosting and cost, and risks and rollback. It produces an
evidence-based report in `docs/architecture/` (verified / assumed / unknown) and then
**stops for owner approval**. No Laravel installation, source changes, database changes,
migrations, redesign, commits, pushes or deployments during the audit.

## 19. Skills

| Skill | Use for |
|---|---|
| `/system-audit` | read-only audits of code, Git, DB, security, tenancy, tests, UI, hosting |
| `/laravel-migration` | planning and executing an approved, feature-by-feature move to Laravel 13 |
| `/database-safety` | schema changes, migrations, Laravel baseline, backups, restores, data fixes |
| `/multi-tenancy-security` | tenant context, membership, scoping, policies, cross-tenant tests |
| `/business-logic` | stock, units, costs, POS, purchases, cash, payments, debts, expenses, audit |
| `/offline-pwa` | service worker, IndexedDB, offline queue, sync, idempotency |
| `/testing-qa` | test planning, execution and honest reporting |
| `/deployment` | preparing (not executing) affordable production deployment |
| `/saas-product-design` | any UI/UX, layout, CSS, view, component or design review work |
