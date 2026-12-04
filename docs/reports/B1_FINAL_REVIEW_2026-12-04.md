# B1 Final Review – 2026-12-04

> **Follow-up (same day):** the owner chose "B1.1 before commit". Gaps S1–S5, S7, S12
> and S13 and the doc drift were fixed in B1.1. See `B1_1_HARDENING_REPORT.md`.

**Scope:** independent review of the uncommitted B1 Laravel foundation on
`phase-4-b1-laravel-foundation`, before asking for commit approval, plus a B2 readiness
assessment. **Read-only.** During this review:
- nothing was changed in code, configuration, the database or Git;
- no commit or push was made;
- no B2 work was started;
- the only file written is this report.

Labels:
- **[V]** verified by a command during this review;
- **[R]** recommendation;
- **[D]** a gap against an approved document or decision.

## 1. Overall verdict

**B1 is safe and sound as a foundation, and can be committed as a snapshot. It is not yet
ready for B2.**

- **What holds:**
  - The real database, the 10.4 fallback and the legacy app are untouched [V].
  - The baseline adopts the existing schema exactly: the real schema is identical to
    `umucyo_dev` minus Laravel's `migrations` table [V].
  - Destructive commands are blocked, and the 13 tests pass [V].
- **What blocks B2:** the review found **3 safety/parity gaps** and **6 hardening gaps**
  (§7). The most important:
  1. **The DB guard can be bypassed** with `DB_URL` or a runtime connection switch, because
     it checks the configuration, not the actual connection [V].
  2. **The Laravel connection runs strict SQL mode**, while the server and the legacy app
     run non-strict. That breaks D-014 and the adoption plan §6, and would make the B2
     model tests disagree with legacy behaviour [V][D].
  3. **The DB session time zone is `SYSTEM`.** It is right on this laptop only by
     coincidence and would be wrong on a UTC Linux server. Financial dates and day
     boundaries depend on it [V].

**Recommendation:**
1. Commit B1 as it is (one commit).
2. Do a small, separately approved **B1.1 hardening** step (§10, B2.0), in its own commit.
3. Only then start B2.

## 2. Verified architecture

| Item | State [V] |
|---|---|
| Framework | Laravel **13.45.0** on PHP **8.4.28**, Composer 2.9.5 (`artisan about`) |
| Direct packages | `laravel/framework` 13.45.0, `laravel/sanctum` 4.5.0, `laravel/tinker` 3.2.0; dev: phpunit 12.5.46, pint 1.32.3, pail 1.3.0, collision 8.9.6, mockery 1.6.15, faker 1.24.1 |
| Lock file | `composer validate`: valid; `composer audit`: no advisories |
| Location | `platform/` (P-004); legacy app untouched at the root |
| Routing | `bootstrap/app.php`: `web`, `api` (**`apiPrefix: 'api/v1'`**), `commands`, `health: '/up'` |
| Routes | `GET /` (stock welcome page), `GET /api/v1/health`, `GET /sanctum/csrf-cookie`, `GET /up`. No business routes, no `storage/{path}` (serving off) |
| Middleware | `$middleware->statefulApi()` (Sanctum session cookies + CSRF for stateful API requests, D-020). Nothing else is customised |
| Exceptions | Stock handler. JSON only when the client sends `Accept: application/json` |
| Auth | Guard `web`, provider `App\Models\User`: the **stock model**, which does not match the legacy `users` table (`full_name`, `password_hash`, `status`…). No route uses it yet |
| Sanctum | guard `web`, `expiration` null, stateful domains = defaults (`localhost`, `localhost:3000/8000`, `127.0.0.1(:8000)`, `::1`); `personal_access_tokens` migration removed |
| CORS | `config/cors.php` not published; framework defaults: paths `api/*`, `sanctum/csrf-cookie`; `supports_credentials` false (correct for a same-origin first-party frontend) |
| Session | `file` driver, cookie `umucyo-bar-session`, `http_only` true, `same_site` lax, `secure` unset, **lifetime 120 min** |
| Logging | `stack` → `single`, level `debug`; `platform/storage/logs` is git-ignored |
| Environment | `.env`: local, `APP_DEBUG=true`, key set, DB = `umucyo_dev`, timezone Africa/Kigali; git-ignored, web 403. `phpunit.xml` forces `umucyo_laravel_test` (`force="true"`) |
| Database | `mariadb` driver, 127.0.0.1:3307. `strict` **true** → session `sql_mode` = `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,…`; server `sql_mode` = `NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION`. Session `time_zone` = `SYSTEM` |
| Baseline | `0001_01_01_000000_adopt_existing_schema` (no-op `up()` with existence check; `down()` refuses); `umucyo:adopt-baseline`; `database/schema/mariadb-schema.sql` (32 tables, 76 FKs, 0 `DROP`, includes the baseline row) |
| Vite/front end | `package.json` + `vite.config.js` + `resources/css/app.css` are the **stock Tailwind 4 scaffold** (not installed, no `node_modules`) [D: P-011 says no Tailwind] |
| Web exposure | `platform/.htaccess` `Require all denied` → 403 for `platform/`, `.env`, `vendor/`, `public/index.php`, `artisan`, the schema dump (port 80). Port 8080's alias has `AllowOverride All`, so the same file applies there (Apache 8080 not running today) |

The architecture matches D-019/D-020 for B1's scope. Not yet present, as planned for later
stages: `organization_user`, SUPER_ADMIN, tenancy middleware and scope, Policies, and
`database` session/cache/queue drivers (B3+).

## 3. Changed and untracked files

Nothing is staged. HEAD is `8ada056`. No change to legacy code, protected files, `tests/`,
`database/`, `scripts/` or `public/` (`git diff --quiet 8ada056 -- …` = 0) [V].

| Path | State | Content |
|---|---|---|
| `CLAUDE.md` | modified (+5/−1) | §2: "Laravel is not installed" → B1 status |
| `PROJECT_STATUS.md` | modified | B0 closed, B1 status, change log |
| `docs/reports/PROJECT_CHECKPOINT_2026-12-04.md` | new | checkpoint |
| `docs/reports/B1_LARAVEL_FOUNDATION_REPORT.md` | new | B1 report |
| `docs/reports/B1_FINAL_REVIEW_2026-12-04.md` | new | this review |
| `platform/` | new, 60 files to track | Laravel skeleton + B1 code (`AppServiceProvider`, `AdoptBaseline`, baseline migration, schema dump, `FoundationTest`, `TestCase`, README, `.htaccess`) |

Ignored and correctly excluded: `platform/.env`, `vendor/`, `.phpunit.result.cache`,
`bootstrap/cache/*.php`, compiled views and `storage/logs/laravel.log`. No secrets in the
files to be tracked (the only `APP_KEY` is in the ignored `.env`).

## 4. Security review

| # | Area | Finding | Severity |
|---|---|---|---|
| S1 | DB guard | `refuseLiveDatabase()` and the `CommandStarting` guard read `config('database.connections.X.database')`. With `DB_URL=mariadb://…/test` the configuration still says `umucyo_dev` while `SELECT DATABASE()` returns `test` [V]. A runtime `config([...]) + DB::purge()` also switches unchecked [V]. **The same works for `bar_management_db`.** The PHPUnit guard is not affected: it checks `SELECT DATABASE()` | **High** (for B1's purpose) |
| S2 | API errors | `/api/v1/<missing>` with a browser `Accept` header returns an HTML 404 [V]. The API should always answer JSON | Medium |
| S3 | Headers | No `X-Frame-Options`/`frame-ancestors`, `X-Content-Type-Options`, `Referrer-Policy` or CSP; `X-Powered-By: PHP/8.4.28` exposed (php.ini `expose_php`) [V] [D: SECURITY_ARCHITECTURE §2] | Medium |
| S4 | Throttling | No rate limit on `/api/v1/*`: 70 of 70 rapid requests returned 200 [V] | Low now (only health); required before auth routes |
| S5 | Session | Lifetime 120 min vs the legacy `APP_SESSION_LIFETIME` = 1800 s (30 min) [V] [D: CLAUDE.md §8]; `secure` unset (fine for local HTTP; production needs `SESSION_SECURE_COOKIE=true`) | Medium |
| S6 | Stock auth stub | `App\Models\User` + `UserFactory` assume Laravel's `users` columns. Any future accidental use of `auth`/`Auth::attempt` would query wrong columns. No route uses it | Low (B3) |
| S7 | Welcome page | `GET /` serves Laravel's default page | Low |
| S8 | Debug | `APP_DEBUG=true` in `.env` and `.env.example`. Fine locally; production must use `APP_ENV=production`, `APP_DEBUG=false`. The HTML 404 body showed no stack trace [V] | Info |
| S9 | Sanctum stateful domains | defaults only; production needs `SANCTUM_STATEFUL_DOMAINS` set to the real host | Info (deployment) |
| S10 | Web exposure | `platform/` is 403 on port 80; the 8080 alias honours `.htaccess` [V] | OK |
| S11 | Dependencies | `composer audit` clean; only approved packages (Laravel defaults + Sanctum) | OK |

## 5. Database safety findings

| Check | Result |
|---|---|
| Real `bar_management_db` used by Laravel or tests | **No.** Row counts of all 31 tables equal the pre-B1 baseline (1 138 rows) [V]. Schema identical to `umucyo_dev` without the `migrations` table (753-line dump) [V]. 0 Laravel tables (`migrations`, `sessions`, `cache`, `jobs`, `personal_access_tokens`, `password_reset_tokens`) [V]. Legacy `schema_migrations` still 3 rows [V] |
| MariaDB 10.4 fallback | Last table update 2026-11-27 22:44:39, 310 audit rows: untouched [V] |
| Automated tests | Forced to `umucyo_laravel_test` (`force="true"`) and refused unless `SELECT DATABASE()` ends in `_test`; refusal proven against `umucyo_dev` in B1 [V] |
| Destructive commands | `migrate:fresh/refresh/reset`, `db:wipe` prohibited (test asserts all four fail) [V]; seeder empty; the baseline `down()` refuses; the schema dump has 0 `DROP`; `migrate` refused on a populated database without the baseline [V] |
| Code scan | No `DROP`, `TRUNCATE`, `delete()`, `dropIfExists`, `migrate:fresh` or `db:wipe` in `platform/app`, `config`, `routes` or `database`, except the guard's own command list and the regex that strips `DROP` [V] |
| Destructive operations executed | Not provable from server logs: `log_bin` and `general_log` are off [V]. From the session record: **none on the real DB or the fallback**. The only `DROP` was Laravel's own drop of the **empty** `migrations` table in the `umucyo_dev` copy, already reported in the B1 report §4 |
| Copies | `umucyo_dev`: 32 tables, the baseline row, row counts equal to the real DB [V]. `umucyo_laravel_test`: 32 tables, 0 business rows, 1 baseline row [V] |
| Legacy app | Login on port 80 → 200 [V]. Legacy code unchanged since `8ada056`. The legacy suites (92/92 reference, etc.) were last run earlier today in B1 with no code change since, so they were not re-run in this review |
| SQL mode | Laravel strict vs server non-strict: **mismatch** (S12, §7) |

## 6. Test-by-test results

Run on 2026-12-04, PHP 8.4.28, `umucyo_laravel_test`: **13 passed, 35 assertions** [V]. The
test database was unchanged afterwards (32 tables, 1 `migrations` row) [V].

| # | Test | What it actually checks | Value |
|---|---|---|---|
| 1 | Unit `that true is true` | nothing (stock example) | **None**: remove |
| 2 | Feature `application returns a successful response` | `GET /` → 200 (the stock welcome page) | **Low**: proves boot only; replace with a real boot test |
| 3 | `runs on the isolated mariadb 10 11 test database` | `DATABASE()` = `umucyo_laravel_test`, version 10.11, port 3307 | High: environment isolation |
| 4 | `platform versions and locale settings` | Laravel 13.x, PHP ≥ 8.4, `app.timezone` and PHP default timezone = Africa/Kigali | Medium (does not check the **DB** time zone) |
| 5 | `baseline adopts the full legacy schema` | 31 tables, 76 FKs, 22 organization FKs, only `audit_logs` nullable, `migrations` = baseline only | High: schema adoption |
| 6 | `health endpoint is versioned and reveals no internals` | `/api/v1/health` exact JSON; `/api/health` 404 | High (no 503 path tested) |
| 7 | `sanctum session cookie endpoint exists` | `/sanctum/csrf-cookie` → 204 | Low–medium (no cookie attribute checks) |
| 8 | `no storage file serving routes` | no `storage/*` routes, no `/api/v1/user` | Medium |
| 9 | `copy database rule` | pure function: `umucyo_dev`/`*_test` allowed, live and look-alike refused | Medium (unit level only) |
| 10 | `destructive database commands are prohibited` | the four commands fail; table count unchanged | High |
| 11 | `schema dump contains no drop statements` | committed dump: 0 `DROP`, 32 `CREATE TABLE`, baseline row | High |
| 12 | `drop statements are stripped from any dump` | the strip function on a synthetic dump | High |
| 13 | `baseline cannot be rolled back` | `down()` throws | Medium |

**Missing tests** (none exist yet):

| Area | Missing |
|---|---|
| Live-DB guard | automated test that boot/commands refuse `bar_management_db`, including via `DB_URL` / runtime switch (would currently **fail**, S1) |
| Command guard | `migrate` refused on a non-copy DB; `migrate` refused on a populated, unadopted DB (both verified manually only) |
| Error handling | API 404/405/500 always JSON; no stack traces when `APP_DEBUG=false` |
| Unauthorized access | a protected route returns 401 JSON (no protected route exists yet; add with the first auth route in B3, or a test-only route now) |
| CSRF | stateful POST without a token → 419 (needs a POST route) |
| Sanctum config | stateful middleware present on the `api` group; cookie `HttpOnly`/`SameSite` |
| Headers/throttle | security headers present; throttle returns 429 |
| DB session | `sql_mode` equals the server's (after S12); `time_zone` = `+02:00` |
| Web denial | HTTP checks that `platform/*` is 403 through the legacy site (a legacy-side CLI test, like S0's) |
| Health degraded | 503 + `"database": false` when the DB is unreachable |

## 7. Missing requirements

| # | Requirement (source) | Gap | Blocks B2? |
|---|---|---|---|
| S1 | Laravel never uses the live DB in B1 (B1 approval, CLAUDE.md §6) | Guard checks the configuration, not the actual connection | **Yes** |
| S12 | D-014 + `DATABASE_ADOPTION_PLAN.md` §6: "until approval, the Laravel connection config must match the server setting" | `strict => true` (Laravel default) | **Yes**: the B2 model tests would run under different semantics than the legacy app |
| S13 | Financial dates in Africa/Kigali (CLAUDE.md §1) | DB session `time_zone` = `SYSTEM`; set `timezone => '+02:00'` on the connection (Kigali has no DST) | **Yes** (before any model writes/reads dates) |
| S2–S5 | `SECURITY_ARCHITECTURE.md` §2, CLAUDE.md §8 | JSON errors, headers, throttle, 30-min session | No (needed before B3 auth) |
| S7, Vite | P-011 (no Tailwind) | stock welcome page + Tailwind scaffold | No (before F0; cheap to remove now) |
| Docs | CLAUDE.md §16 | `DATABASE_ADOPTION_PLAN.md` §2 is **pre-003** (says nullable `organization_id`, 62 FKs, global-only uniques); `TESTING_STRATEGY.md` §2 names `umucyo_test` + `RefreshDatabase` (B1 uses `umucyo_laravel_test` and prohibits `migrate:fresh`, so `RefreshDatabase` cannot be used); `TARGET_ARCHITECTURE` says `database` drivers (B1 uses file/sync until B3) | **Yes** for the adoption plan (B2's source of truth) |
| CI | `TESTING_STRATEGY.md` §4 | the workflow does not run Laravel tests or `composer audit` | No |

## 8. Risks and recommendations

| Risk | Recommendation [R] |
|---|---|
| Guard bypass (S1) | Check the **actual** database on every new connection: listen to `Illuminate\Database\Events\ConnectionEstablished`, run `SELECT DATABASE()`, refuse `bar_management_db` (and in commands, anything not a copy). Keep the config checks as a first line. Add tests using `DB_URL` and a runtime switch (aimed at a harmless copy) |
| SQL-mode divergence (S12) | Set the Laravel connection to `'strict' => false` with explicit `'modes'` equal to the server's `NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION`, plus a test asserting the session `sql_mode`. Strict mode for both apps stays a separate D-014 decision |
| Time zone (S13) | `'timezone' => '+02:00'` on the connection, plus a test. The legacy app relies on the server/system zone today, so check that legacy `NOW()` matches on the production server (deployment checklist) |
| Docs drift | Regenerate `DATABASE_ADOPTION_PLAN.md` §2 from the live schema (inventory §10) as the first B2 document; correct `TESTING_STRATEGY.md` §2 |
| Hardening gaps S2–S5, S7 | One small B1.1 change: API JSON errors (`shouldRenderJsonWhen` for `api/*`), a `SecurityHeaders` middleware, `throttle:api`, `SESSION_LIFETIME=30`, remove the welcome route and the Tailwind scaffold (keep `vite` + `laravel-vite-plugin` for F0) |
| MariaDB 10.11 not a service | It stopped after both reboots. Register `mysql-xamp84` as an automatic service (approval) |
| No server-side query log | Optional for audits: enable `general_log` only on test runs, never on real data |
| Real-DB adoption at cutover | Will need `umucyo:adopt-baseline` on `bar_management_db`, which the guard deliberately refuses. That is its own approval and change |

## 9. Exact proposed commit message

To be used only after the owner approves the commit. Stage by name: `CLAUDE.md`,
`PROJECT_STATUS.md`, the three `docs/reports/` files above and `platform/`.

```text
B1: Laravel 13 foundation in platform/ (baseline adoption, DB safety guards)

- Laravel 13.45.0 + Sanctum 4.5 on PHP 8.4 in platform/, web-denied by
  platform/.htaccess; versioned API prefix /api/v1 with statefulApi()
  (Sanctum session cookies, D-020); only GET /api/v1/health.
- Baseline 0001_01_01_000000_adopt_existing_schema adopts the 31 legacy
  tables (76 FKs) without creating or changing any; umucyo:adopt-baseline
  records it on existing copies; schema dump without DROP statements.
- DB guards: live bar_management_db refused, migrate/seed/schema:dump only
  on umucyo_dev or *_test, destructive commands prohibited, migrate refused
  on populated databases without the baseline; tests forced to
  umucyo_laravel_test and refused elsewhere.
- Runs only on the copies umucyo_dev / umucyo_laravel_test (MariaDB 10.11).
  The real database and the 10.4 fallback are untouched; no legacy file
  changed.
- Docs: B1 report, final review, project checkpoint, CLAUDE.md and
  PROJECT_STATUS.md.

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
```

## 10. Recommended B2 scope and sequence

### B2 readiness (verified against the live schema, read-only)

| Prerequisite | State |
|---|---|
| All 31 tables inventoried | **Yes** [V]: below. The existing adoption-plan table is outdated (§7) |
| Columns and types understood | **Yes** [V]: INT UNSIGNED ids (BIGINT for `audit_logs`, `sync_log`); `schema_migrations` PK is `migration` varchar |
| PKs and FKs | 76 FKs: all `RESTRICT` except `audit_logs.user_id` `SET NULL`; no triggers, views, routines or generated columns [V] |
| Tenant relationships | 22 tables with `organization_id` (NOT NULL + FK, except nullable `audit_logs`); child tables via parent: `product_units`, `product_price_history`, `purchase_items`, `sale_items`, `payments`, `bar_tables`; global: `organizations`, `roles`, `schema_migrations` [V] |
| Unique constraints | 11 organization-scoped uniques **plus** 18 global uniques still in place (e.g. `products.product_code`/`barcode`, `sales.receipt_no`, `users.username`/`email`, `sync_log.uq_sync_client`) until migration 004 [V]. Models must respect both |
| Financial and stock fields | 32 `decimal(15,2)` money columns; 5 `decimal(15,4)` cost columns (`products.avg_cost`, `sale_items.unit_cost`, `purchase_items.cost_per_base_unit`, `stock_movements.unit_cost`, `order_items.unit_cost_snapshot`); **all quantities are integer base units** (`quantity`, `base_quantity`, `quantity_in_stock`, `quantity_change`, `balance_after`, `min_stock`) [V]. Cast decimals as `decimal:2`/`decimal:4` strings, never float; quantities as int |
| Legacy naming differences | `users.password_hash` (not `password`), `users.full_name` (not `name`), `users.status` enum; 26 enum columns; 4 `tinyint(1)` booleans; `sync_log.payload` longtext (JSON as text) [V] |
| Timestamps | Only `categories`, `customers`, `customer_debts`, `products`, `purchases`, `suppliers` and `users` have `created_at` + `updated_at`. The others have only `created_at` or **neither** (`cash_sessions`, `debt_payments`, `order_items`, `payments`, `product_price_history`, `purchase_items`, `sale_items`, `sync_log`, `table_sessions`, which use their own `opened_at`/`paid_at`-style columns) [V]. Eloquent's default timestamps would write missing columns, so each model must set `$timestamps`/`UPDATED_AT` explicitly |
| Models cannot change the schema | Models alone never issue DDL. The baseline is a no-op, migrations are additive and approval-gated, and destructive commands are prohibited. B2 adds **no migrations** |

**Verdict:** the schema is understood well enough for B2, **after** B2.0 below.

### Sequence (each sub-step reviewed; B2 itself needs approval)

- **B2.0 – Pre-conditions (B1.1 hardening, separate approval and commit):**
  - S1 actual-DB guard;
  - S12 SQL mode matching the server;
  - S13 DB time zone `+02:00`;
  - S2–S5 and S7 hardening;
  - refresh `DATABASE_ADOPTION_PLAN.md` §2 from the live schema;
  - correct `TESTING_STRATEGY.md` §2;
  - add the missing tests from §6.
- **B2.1 – Conventions and tenancy primitives (no behaviour yet):**
  - `TenantContext` (throws when unset);
  - the `BelongsToOrganization` trait (global scope + `creating` hook);
  - an append-only concern that refuses update/delete for ledgers;
  - a `Money`/decimal policy;
  - PHP backed enums mirroring the 26 enum columns exactly.
- **B2.2 – Reference models:** `Organization`, `Role`, `Location`, and `User` mapped to the
  legacy columns (`password_hash` via `getAuthPassword()`, no login yet; login is B3).
- **B2.3 – Master-data models:** `Category`, `Product`, `ProductUnit`,
  `ProductPriceHistory`, `Supplier`, `Customer`, `ExpenseCategory`, `BarArea`, `BarTable`.
- **B2.4 – Transactional and ledger models:** `Purchase`, `PurchaseItem`,
  `StockAdjustment`, `StockMovement`, `Sale`, `SaleItem`, `Payment`, `CashSession`,
  `CashTransaction`, `CustomerDebt`, `DebtPayment`, `Expense`, `TableSession`, `Order`,
  `OrderItem`, `SyncLog`, `AuditLog`. `schema_migrations` gets no model.
- **Rules:**
  - explicit `$table`;
  - explicit `$fillable` that never includes `organization_id`, and never `$guarded = []`;
  - decimal string casts and integer quantities;
  - relationships that match **each** of the 76 FKs;
  - append-only ledgers;
  - no deletes on financial records;
  - **no migrations, no seeders, no write paths outside tests**.
- **B2 tests (on `umucyo_laravel_test`, fixtures inside `DatabaseTransactions`):**
  - a meta-test that every FK in `information_schema` has a matching relationship;
  - cast and enum round-trips;
  - the global scope and `creating` hook, including cross-tenant isolation per model;
  - mass assignment of `organization_id` ignored;
  - ledger update/delete refused;
  - a schema-unchanged check (no-data dump before and after equal);
  - the legacy suites still green.
- **Exit:** all green, no schema diff on any database, a report, owner review. Then B3
  (identity, `organization_user`, SUPER_ADMIN, Policies).

## 11. Owner approvals required

| # | Approval | Notes |
|---|---|---|
| 1 | **Commit B1** with the message in §9 on `phase-4-b1-laravel-foundation` | Push is a separate approval |
| 2 | **Push** the branch (optional) | No merge or PR |
| 3 | **B1.1 hardening** (B2.0): actual-DB guard, SQL-mode match, DB time zone, JSON errors, security headers, throttle, 30-min session, removal of the welcome page and Tailwind scaffold, missing tests, doc corrections | Code/config/docs only; no DB change |
| 4 | **Decision: SQL mode of the Laravel connection.** Proposed new entry **P-014**: "Until the D-014 strict-mode review is approved, the Laravel connection uses exactly the server's `sql_mode` (`strict => false`, explicit modes); both apps switch to strict together after the review." | Not yet written to `DECISIONS.md` |
| 5 | **Decision: test database conventions.** Proposed **P-015**: "Laravel tests use `umucyo_laravel_test`, loaded from the committed schema dump; `RefreshDatabase` is not used (destructive commands are prohibited); tests use `DatabaseTransactions` and their own fixtures." It supersedes `TESTING_STRATEGY.md` §2's `umucyo_test`/`RefreshDatabase` | Not yet written to `DECISIONS.md` |
| 6 | **Decision: session/cache/queue drivers.** Proposed **P-016**: "`file`/`sync` until B3; `database` drivers (TARGET_ARCHITECTURE) arrive with B3 as additive Laravel migrations on the copies, real DB only at cutover." | Not yet written to `DECISIONS.md` |
| 7 | **B2 start** (sequence §10) after 1 and 3 | Models only; no migrations |
| 8 | Optional: register MariaDB 10.11 as a Windows service | Environment change |

`DECISIONS.md` and `PROJECT_STATUS.md` were **not** changed by this review.
`PROJECT_STATUS.md` was checked and contains no factual error about B1. It correctly says
B1 is uncommitted with 13/13 tests.
