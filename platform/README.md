# ServeGrid – Laravel platform (`platform/`)

ServeGrid is the software, a CodeBridge Academy product. Umucyo Bar is one of the organizations that use it (D-142).

The Laravel 13 backend that will gradually replace the legacy PHP app at the repository
root (backend first, D-019; architecture D-020). **Status: B1 foundation + B2 models + B3
identity & tenancy + B4 master data API + B5 inventory & purchasing (committed, not pushed).** The legacy app stays the working system and the fallback.

## Rules that are enforced in code

| Guard | Where |
|---|---|
| Never use the live `bar_management_db` (B1) | `AppServiceProvider`: on boot (configured name) **and** on every new connection (`ConnectionEstablished` → `SELECT DATABASE()`), so `DB_URL`, runtime config changes and reconnects cannot bypass it |
| `migrate*`, `db:seed`, `schema:dump`, `umucyo:adopt-baseline` only on `umucyo_dev` or `*_test` | `CommandStarting` listener, checked against the configured **and** the actual database |
| `migrate:fresh/refresh/reset`, `db:wipe` always refused | `DB::prohibitDestructiveCommands(true)` |
| `migrate` refused on a DB with tables but no recorded baseline | `CommandStarting` listener |
| Schema dumps never contain `DROP TABLE` | `CommandFinished` listener strips them |
| Tests only on a `*_test` DB | `tests/TestCase.php` + `phpunit.xml` (`force="true"`). `TestCase` also re-enables the command events, which Laravel switches off under PHPUnit, so the command guard protects `$this->artisan()` too |
| Same `sql_mode` as the server and the legacy app (D-014), DB time zone `+02:00` | `config/database.php` (`strict => false`, explicit `modes`, `timezone`) |
| API answers JSON only; 401 (not a redirect) for guests; security headers; 60 requests/min | `bootstrap/app.php`, `App\Http\Middleware\SecurityHeaders` |
| Tenant models: reads scoped to `TenantContext` and fail closed; `organization_id` only from the context; ledgers append-only; financial records never deleted; no bulk insert/truncate | `app/Support/Tenancy`, `app/Models/Concerns`, `app/Support/Database/GuardedBuilder.php` |
| Not reachable through the legacy site | `platform/.htaccess` → 403 |

## Local setup (PHP 8.4, MariaDB 10.11 on 3307)

```powershell
cd C:\xampp\htdocs\umucyo-bar\platform
C:\composer\composer84.cmd install
copy .env.example .env; C:\xamp84\php\php.exe artisan key:generate
```

The databases are copies, never the real DB:

- `umucyo_dev`: restored from a verified dump, adopted with
  `php artisan umucyo:adopt-baseline` (it records the baseline; it changes no table).
- `umucyo_laravel_test`: empty; `php artisan migrate --force` with
  `DB_DATABASE=umucyo_laravel_test` loads `database/schema/mariadb-schema.sql`.

`schema:dump` and the schema load need `C:\xamp84\mysql\bin` on `PATH`.

```powershell
$env:PATH = "C:\xamp84\mysql\bin;$env:PATH"; C:\xamp84\php\php.exe artisan test
```

## Run it locally

```powershell
cd C:\xampp\htdocs\umucyo-bar\platform
C:\xamp84\php\php.exe artisan serve --port=8000
```

Open `http://127.0.0.1:8000` (use the IP: `artisan serve` listens on 127.0.0.1, while
`localhost` may resolve to IPv6 `::1` on Windows and be refused). `/` redirects to `/login`.

Requirements: PHP 8.4 (`C:\xamp84`), the `platform/.env` pointing at `umucyo_dev` on
MariaDB **10.11, port 3307**, and MariaDB running (`C:\xamp84\xampp-control.exe`). Starting
a server from the repository root (`dev_router.php`) serves the **legacy** app, not this one.

A fresh clone has no `platform/.env` at all: copy `.env.example`, run `key:generate` and set
`DB_*` as above before starting, or the app cannot boot.

### Sign-in answers 403 on another port or host

Sanctum only issues its session cookie to stateful hosts: `localhost`, `localhost:3000`,
`127.0.0.1`, `127.0.0.1:8000`, `::1` and whatever `APP_URL` carries, by default. Served on any
other port (`localhost:8001`), LAN IP or tunnel, the sign-in request is refused with
`403 "A first-party session cookie is required."` Add the host you actually open:

```
SANCTUM_STATEFUL_DOMAINS=localhost:8001,127.0.0.1:8001
```

Restart `artisan serve` and `php artisan config:clear` afterwards.

## Baseline

`database/migrations/0001_01_01_000000_adopt_existing_schema.php` adopts the 31 legacy tables
(76 FKs, legacy migrations 001–003) as they are. Its `up()` only checks that the tables
exist, and its `down()` always refuses. Every later migration is additive and needs owner
approval (CLAUDE.md §6).

## Not yet done (later stages)

- Laravel-owned tables: `organization_user`, `platform_admins` (B3, copies only); `jobs` tables with the first async work (P-016).
- Models: **done in B2** (30 models, `app/Support/Tenancy`, ledger guards; see `docs/reports/B2_MODELS_REPORT.md`).
- Authentication: **done in B3** (`/api/v1/auth/*`, Sanctum session cookie, legacy hashes, no rehash; platform guard `/api/v1/platform/*`). Operator commands: `umucyo:reconcile-memberships`, `umucyo:platform-admin:create`.
- Master data API: **done in B4** (`/api/v1/categories`, `/products`, `/product-units/*`,
  `/suppliers`, `/customers`; Policies, Form Requests with the legacy messages, Actions in
  `app/Actions`). Parity with the legacy controllers: `tests/Feature/MasterData/MasterDataParityTest.php`
  against `../tests/reference/legacy_master_data_fingerprint.json`. Regenerate the reference
  with `tests/legacy_master_data_reference.php` (root, `*_test` DB) whenever the scenario changes.
- Inventory & purchasing: **done in B5** (`/api/v1/stock/*`, `/purchases`; `App\Services\{Money,CostingService,StockLedger}`:
  exact decimal costing, the only stock writer). Parity: `tests/Feature/Purchasing/InventoryPurchasingParityTest.php`
  against `../tests/reference/legacy_inventory_purchasing_fingerprint.json` (regenerate with
  `tests/legacy_inventory_purchasing_reference.php` on **PHP 8.2**); cost vectors: `tests/legacy_costing_vectors.php` (PHP 8.2).
  Supplier payments: B6.
- Money: **built in B6** (`/api/v1/cash/*`, `/expenses`, `/customers/{id}/payments|debts|statement`, `/purchases/{id}/pay`;
  `App\Services\CashLedger` is the only `cash_transactions` writer). Parity: `tests/Feature/Money/MoneyParityTest.php`
  against `../tests/reference/legacy_money_fingerprint.json` (regenerate with `tests/legacy_money_reference.php` on **PHP 8.2**).
- Sales: **built in B7** (`POST|GET /api/v1/sales`, `GET /api/v1/sales/{id}`, `POST /api/v1/sales/{id}/cancel`; checkout needs a
  `client_id`, duplicates answer 409, P-027). Parity: `tests/Feature/Sales/SalesParityTest.php` against
  `../tests/reference/legacy_sales_fingerprint.json` (regenerate with `tests/legacy_sales_reference.php` on **PHP 8.2**).
  Concurrency (real processes, commits a test organization): `$env:RUN_CONCURRENCY='1'; php artisan test --filter=SalesConcurrencyTest`.
  Run Laravel tests in a shell **without** exported `DB_*` variables (they override phpunit.xml).
- Tables and tabs: **built in B8** (`/api/v1/areas`, `/tables`, `/table-sessions/*`: open, draft items, serve, settle, close,
  void, transfer, merge; settle needs a `client_id`, P-033). Parity: `tests/Feature/Tables/TablesParityTest.php` against
  `../tests/reference/legacy_tables_fingerprint.json` (regenerate with `tests/legacy_tables_reference.php` on **PHP 8.2**).
  Concurrency: `$env:RUN_CONCURRENCY='1'; php artisan test --filter=TablesConcurrencyTest`.
- Routing between the legacy app and Laravel (P-004).
