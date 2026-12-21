# ServeGrid

**Run Your Hospitality Business Smarter.** A CodeBridge Academy Product.

ServeGrid is a multi-tenant hospitality management platform that helps bars, restaurants, cafés, lounges, hotels and other
hospitality businesses manage their operations from one connected system.

**Names:** ServeGrid is the software (`platform/`). Umucyo Bar is an organization that uses it. The software grew out of that
bar's own system, *Umucyo Bar – BSSBMS* (Bar Stock, Sales and Business Management System): the old app in this folder, the
repository, the databases and some technical names still carry that name on purpose (D-142,
`docs/reports/SERVEGRID_REBRANDING_REPORT.md`).

The **legacy app** (repository root) is plain PHP, written with **functions only** (no classes, no framework, no ORM, no build
step), arranged in the same MVC style as the ILMS project: a single `route.php` front
controller, `app/controllers`, `app/models`, `app/services`, `app/validators`,
`app/helpers`, `app/middleware` and `app/views`.

## Two apps: which one are you starting?

This repository holds **both** the legacy app and its Laravel replacement:

| App | Folder | PHP | Started with |
|---|---|---|---|
| Legacy app (still authoritative, the fallback) | repository root | 8.2+ (`C:\xampp`) | `php -S ... dev_router.php` or Apache |
| **Laravel platform (the new version)** | `platform/` | **8.4** (`C:\xamp84`), MariaDB 10.11 on **3307** | `artisan serve` (see below) |

Starting the server from the repository root **always opens the old app** — that is not a
broken build, it is the legacy front controller `route.php`. To see the new version, start
it from `platform/`.

### Run the new version (Laravel, port 8000)

```bash
cd C:/xampp/htdocs/umucyo-bar/platform
C:/xamp84/php/php.exe artisan serve --port=8000
```

Then open **`http://127.0.0.1:8000`** (not `localhost:8000`: `artisan serve` binds
127.0.0.1 only, and on Windows `localhost` can resolve to IPv6 `::1` and be refused).
`/` redirects to `/login`.

The platform works only on copies of the data: `umucyo_dev` (the working copy) and
`umucyo_laravel_test`; the code refuses the real `bar_management_db`. It also refuses to
run on PHP below 8.3, and MariaDB 10.11 must be running (`C:\xamp84\xampp-control.exe`, port
3307) or pages answer "Service temporarily unavailable". Full setup: `platform/README.md`.

## Run the legacy app (any PHP 8.2+ stack)

1. Copy `app/config/connection.php` style: create a `.env` from `.env.example` and set
   `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
2. In MySQL create the database (utf8mb4):
   ```sql
   CREATE DATABASE bar_management_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
3. Import `database/schema.sql`, then `database/seed.sql`.
4. Start the PHP built-in server **from the project folder** (`dev_router.php` must be reachable):
   ```bash
   # Windows/XAMPP (PHP not on PATH): use the full path, e.g.
   C:/xampp/php/php.exe -S localhost:8000 -t . dev_router.php
   # any stack where `php` is on PATH:
   php -S localhost:8000 -t . dev_router.php
   ```
   or put the folder under your Apache/Nginx document root and open
   `http://localhost/umucyo-bar/`.
5. Open `http://localhost:8000/` (it redirects to `/auth/login`).

Notes for the built-in server:

- Keep the terminal window open; `Ctrl+C` stops it. Add `-t .` only when it is started
  from the project folder.
- If the browser shows "This site can't be reached", the server is not running (or another
  process already uses port 8000 — pick `8001`).
- If pages show "Service temporarily unavailable", MariaDB is down: start it from
  `C:\xamp84\xampp-control.exe` (MariaDB 10.11 on port 3307).
- `dev_router.php` applies the same rewrite as `.htaccess` (pretty URL →
  `route.php?url=...`), so pretty addresses such as `/auth/login` work there too.
- File and folder names are case-sensitive on Linux; keep them exactly as in the repo.

Default database: `bar_management_db`, user `root`, empty password.

### Clean checkout: the legacy app defaults to the real database

`app/config/connection.php` falls back to `localhost:3306` / `bar_management_db` / `root`
with an empty password whenever `DB_*` is unset. A fresh clone has no `.env`, so starting
the legacy app straight away connects to the **real** database. Set the credentials first:

```bash
cp .env.example .env    # then set DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD
```

For local development point it at `127.0.0.1:3307` (MariaDB 10.11) and a copy of the data
such as `umucyo_live1011_test`, never `bar_management_db`: the CLI tests read the
environment first and then `.env`, and `tests/acceptance.php` writes and deletes rows.

## Run it (WAMP)

1. Copy the `bssbms3mod` folder to `C:\wamp64\www\`.
2. In phpMyAdmin run `database/schema.sql`, then `database/seed.sql`.
3. Open `http://localhost/bssbms3mod/` (the root `.htaccess` sends every address to
   `route.php`, like ILMS does).

## Log in

Default accounts (password for all three is `Admin@123`, change it!):

| Username | Role | What they can do |
|---|---|---|
| `admin` | owner | full access |
| `manager` | manager | products, purchases, sales, reports, expenses, cash, customers, settings |
| `cashier` | cashier | POS sales, payments, cash session, customers |
| `stock` | stock_manager | products, categories, purchases, stock, stock reports |

You can sign in with the username **or** the email.

## How a request travels

```
browser -> route.php
  1. reads the module and the action from the address (?url=module/action)
  2. checks login, account status and the CSRF token (app/Middleware/auth.php)
  3. re-reads the account on every request; a deactivated user is logged out
  4. tenant guard: a logged-in user always operates inside exactly one active
     organization (app/Helpers/tenant_context.php)
  5. loads app/Controllers/{module}_controller.php and calls
     handle{Module}Request($action, $data, $conn)
        controller: role checks, reads the form, validates it
        -> validator: the form rules (app/validators)
        -> service: the business rules, in ONE transaction (app/services)
        -> model: the database queries (app/models, only database data)
        -> render('view', [...])  shows the view inside layouts/main.php
```

## Folder map

```
route.php               front controller: ?url=module/action
.htaccess               rewrites every pretty URL to route.php
dev_router.php          PHP built-in server router (serves static files + route.php)
composer.json           PHP >= 8.2 only; scripts: lint, check-paths, migrate
.env.example            copy to .env for database credentials
database/
  schema.sql            CREATE DATABASE + all 21 tables
  seed.sql              roles, users, categories, suppliers, products, customers, floor
  upgrade-v2.1.sql      premium POS tables (areas, tables, table_sessions, orders...)
  upgrade-v2.2-offline.sql  offline: sync_log table
  ERD.md / erd.png / erd.svg
  migrations/
    20261115_001_multitenancy_foundation.sql
    20261115_002_multitenancy_aggregates.sql
    README.md
  backup/.gitkeep
app/
  config/
    app.php             env loading, APP_* constants, error handling
    connection.php      the ONE MySQL connection ($conn)
  Controllers/          one file per module: handle{Module}Request($action,$data,$conn)
  Models/               database queries only; returns ['success','error','data','msg']
  Services/             business rules + transactions (one transaction per workflow)
  Validators/           form rules only (no SQL, no HTML)
  Helpers/
    php_helper.php      executeQuery, paged_query, db_begin/commit/rollback
    app_helper.php      url, e, render, redirect, pagination
    tenant_context.php  multi-tenant guards (Phase 2)
    logger.php          app_log() -> storage/logs/
    xlsx_helper.php     builds .xlsx in memory (no library needed)
  Middleware/auth.php   session, flash, CSRF, login, roles
  Views/                HTML pages; layouts/ and partials/ are shared
public/assets/          css, js, video, icons, manifest
storage/                logs, exports, backups
tests/                  CLI tests + Playwright browser suite
scripts/                lint, verify-case-sensitive-paths, migrate, demo_login
docs/
  DEMO_SCRIPT.md        the 17-step demonstration
  OFFLINE_MODE.md       how offline selling and sync work
  TESTING_CHECKLIST.md  the acceptance tick list
```

## Separation of the layers

| Layer | Folder | Contains | Never contains |
|-------|--------|----------|----------------|
| Controller | `app/Controllers` | reads the form, role checks, flash messages, which view to show | SQL, business rules, HTML |
| Validator | `app/Validators` | the form rules (returns a list of errors) | SQL, HTML |
| Service | `app/Services` | business rules, transactions, stock and money changes | HTML, echoing |
| Model | `app/Models` | database queries only (through executeQuery) | rules, HTML |
| View | `app/Views` | HTML only (front end) | SQL |

## Naming rules

| Kind | Style | Examples |
|------|-------|----------|
| Controller | `{module}_controller.php` with `handle{Module}Request` | `product_controller.php`, `handleProductRequest` |
| Model | `{module}_model.php` | `product_model.php`, `sale_model.php` |
| Service | `{module}_service.php` | `sale_service.php`, `table_service.php` |
| Validator | `{module}_validator.php` | `product_validator.php` |
| Query | `verb_noun` | `search_products`, `find_customer`, `create_user` |
| Service (rules) | `verb_noun` | `create_sale`, `cancel_purchase`, `deposit_cash` |
| Helpers | short and clear | `url`, `e`, `flash`, `render`, `has_role`, `csrf_field`, `executeQuery` |

Every model and service function receives `$conn`, and every database query returns the
same shape: `['success' => bool, 'error' => bool, 'data' => mixed, 'msg' => string]`.

## Offline mode (v2.2)

The bar keeps working when the internet drops, and everything syncs safely when it returns:

- The app is installable and offline-capable: `public/sw.js` (served at the project root
  by `.htaccess` so its scope covers the whole app) plus `public/manifest.webmanifest`.
  The app shell and visited pages are cached; the data the screens need (products with
  units and prices, categories, customers with limits and debts, the open cash session,
  expense categories) is cached in IndexedDB and refreshed from `sync/data` on every page
  load.
- A status bar at the bottom of every page shows **Online / Offline / Syncing / N
  waiting to sync**, and a **Needs attention** panel lists every action the server
  rejected, with the reason and a Retry / Discard button. Nothing is lost silently.
- While offline you can sell at the POS (cash and Mobile Money only, walk-in customer
  only), add draft drinks to a table tab, confirm a served round, take a tab payment (cash
  / Mobile Money) and record expenses (cash / Mobile Money). Everything else is clearly
  marked **online only** and is disabled.
- Every queued action carries a unique idempotency key. When the connection returns, the
  queue is sent in order to `sync/push`, where the server stays the authority: it
  re-checks stock, prices, the cash session, roles and CSRF using the same business
  functions as online, then answers accepted or rejected with a reason. A retry can never
  duplicate a sale or payment (UNIQUE `sync_log.client_id`).
- If a session or token expires during sync, the app asks you to sign in again and then
  continues automatically. If stock is no longer enough at sync time, that action is
  rejected with a clear message - stock can never go below zero.
- No passwords are ever stored offline. Logging out clears the cached data and the queue
  (with a warning when unsynced items exist). Every synced action is audited.

Details and diagrams: `docs/OFFLINE_MODE.md`.
To apply on an existing database run `database/upgrade-v2.2-offline.sql` once (adds the
`sync_log` table).

Automated offline tests (Playwright): `tests/browser/offline.spec.js`; manual checklist:
`docs/TESTING_CHECKLIST.md`.

## Database: 21 tables, 38 foreign keys

See `database/ERD.md` (also `erd.png` and `erd.svg` for printing).

The most important relationships:

| Relationship | One side (parent) | Many side (foreign key) |
|---|---|---|
| One category has many products | `categories` | `products.category_id` |
| One supplier has many purchases | `suppliers` | `purchases.supplier_id` |
| One purchase has many purchase items | `purchases` | `purchase_items.purchase_id` |
| One product appears in many purchase items | `products` | `purchase_items.product_id` |
| One customer has many sales | `customers` | `sales.customer_id` |
| One sale has many sale items | `sales` | `sale_items.sale_id` |
| One product appears in many sale items | `products` | `sale_items.product_id` |
| One sale can have multiple payments (split payments) | `sales` | `payments.sale_id` |
| One customer can have multiple debt payments | `customers` | `debt_payments.customer_id` |
| One product has many stock movements | `products` | `stock_movements.product_id` |
| One user records many transactions | `users` | `sales.sold_by` |

Design decisions worth knowing:

- Stock is stored in the **base unit** (`bottle` or `can`). `product_units.conversion_factor`
  converts crates and packs (1 crate = 20 bottles), so selling 7 bottles from 1 crate leaves 13.
- `sale_items.unit_cost` copies the weighted average cost **at the moment of the sale**, so
  profit stays correct when prices change later.
- `stock_movements` records every change of stock (purchase, sale, cancellation, adjustment)
  with the balance after it.
- `cash_transactions` records every cash movement of a `cash_sessions` row, which is how the
  daily cash reconciliation is calculated.
- Credit is tracked separately from cash: `sales.credit_amount` -> `customer_debts` ->
  `debt_payments`.
- Every table that records an action stores the responsible user (`created_by`, `sold_by`,
  `recorded_by`, ...) and `audit_logs` keeps the history of sensitive operations.
- All tables use `ON DELETE RESTRICT` (financial records can never be deleted by accident);
  `audit_logs.user_id` is `SET NULL`.

Multi-tenant foundation (Phase 2): every business table is owned by an organization via
`organization_id` (NOT NULL + FK + tenant-scoped unique index). The tenant context file
`app/Helpers/tenant_context.php` derives the active organization from the authenticated
user, enforces that it is active, that the user belongs to it, and that no other
organization's rows can be touched by the request.

## Development

```bash
composer lint        # php -l on every PHP file
composer check-paths
composer migrate     # apply pending database migrations
```

CLI tests:
```bash
php tests/render.php            # render every screen through the real front controller
php tests/Console_login_test.php
php tests/cross_tenant_test.php
php tests/other_feature_test.php
php tests/acceptance.php        # floor / sale cycle through service functions
```

The full checklist and manual acceptance script: `docs/TESTING_CHECKLIST.md`
and `docs/DEMO_SCRIPT.md`.
