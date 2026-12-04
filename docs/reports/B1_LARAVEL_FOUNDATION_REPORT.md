# B1 – Laravel Foundation Report

**Date:** 2026-12-04 · **Approval:** owner, "Approve B1" (scope: `PROJECT_CHECKPOINT_2026-12-04.md` §6)
· **Branch:** `phase-4-b1-laravel-foundation` (from `8ada056`) · **Status:** built and tested,
**not committed**. Labels: **[V]** verified by command.

## 1. What was done

| Step | Result |
|---|---|
| 1 Branch | `phase-4-b1-laravel-foundation` created from `8ada056`. The two uncommitted checkpoint docs moved with it [V] |
| 2 Web denial first | `platform/.htaccess` (`Require all denied`) created **before** any install. HTTP 403 for `platform/`, `.env`, `vendor/`, `public/index.php`, `artisan`, the schema dump [V] |
| 3 Install | `composer create-project laravel/laravel:^13.0` (PHP 8.4.28, Composer 2.9.5, `--no-scripts`, so no automatic SQLite migrate) into a scratch folder, then moved into `platform/`. **Laravel Framework 13.45.0**, PHPUnit 12.5.46, **laravel/sanctum 4.5**. Composer: "No security vulnerability advisories found" [V] |
| 4 Databases | Fresh real-DB backup `C:\umucyo-backups\2026-12-04_b1_source_bar_management_db_10.11.sql` (129 223 bytes, "Dump completed", sha256 `8664cae3f56583ba…` in `.sha256`). Restored into **`umucyo_dev`**: 31 tables, 1 138 rows, 76 FKs, row counts identical to the real DB (so the backup is restore-verified). **`umucyo_laravel_test`** created empty [V] |
| 5 Baseline | `umucyo_dev` adopted with `umucyo:adopt-baseline`: creates Laravel's `migrations` table and records `0001_01_01_000000_adopt_existing_schema`; **no business table created or changed**. `schema:dump` → `database/schema/mariadb-schema.sql` (31 + 1 tables, 76 FKs, 0 `DROP`). `migrate` on the empty test DB loaded it: 32 tables, 76 FKs, the baseline row, 0 data rows. Its schema is **byte-identical** to `umucyo_dev` (no-data dump md5 `459de560…` on both) [V] |
| 6 Verification | See §3 |

## 2. Configuration and code (all in `platform/`)

| Item | Setting |
|---|---|
| `.env` (git-ignored, web-denied) | `mariadb` → 127.0.0.1:3307 `umucyo_dev`, root, empty password (D-016, dev only); `APP_TIMEZONE=Africa/Kigali`; `SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync` (no Laravel tables yet) |
| `config/app.php` | timezone from `APP_TIMEZONE`, default `Africa/Kigali` |
| `config/filesystems.php` | local disk `serve` off: no `storage/{path}` routes |
| `bootstrap/app.php` | `apiPrefix: 'api/v1'`; `$middleware->statefulApi()` (Sanctum session cookies, D-020) |
| `routes/api.php` | only `GET /api/v1/health` (`{"status":"ok","database":true}`, no internals). The stock `/user` route was removed |
| `composer.json` | `setup` and `post-create-project-cmd` no longer run `migrate`, SQLite creation or npm |
| Removed stock files | the 3 default migrations (`users`, `cache`, `jobs`: they would collide with or add tables) and Sanctum's `personal_access_tokens` migration (not needed for session-cookie auth; decided in B3) |
| `database/seeders/DatabaseSeeder.php` | emptied (the stock one creates a user) |
| `app/Providers/AppServiceProvider.php` | DB safety guards (table below) |
| `app/Console/Commands/AdoptBaseline.php` | `umucyo:adopt-baseline`: copies only; requires the legacy tables and legacy migration 003; writes only `migrations` |
| `database/migrations/0001_01_01_000000_adopt_existing_schema.php` | no-op `up()` that refuses if the legacy tables are missing; `down()` always refuses |
| `phpunit.xml`, `tests/TestCase.php` | tests forced to `umucyo_laravel_test`; every test refuses a non-`*_test` DB (checked against `SELECT DATABASE()`) |
| `tests/Feature/FoundationTest.php` | 11 read-only B1 tests |
| `README.md` | replaced the stock README with the platform rules and setup |

**Guards, each proven to refuse [V]:**

| Attempt | Result |
|---|---|
| Any command with `DB_DATABASE=bar_management_db` | "Refused: Laravel is not approved to use the live database" |
| `migrate:install` on a non-copy DB | refused |
| `migrate:fresh`, `db:wipe` | "prohibited" (also `migrate:refresh` and `migrate:reset`, in the tests) |
| `migrate` on a populated copy without the baseline (`umucyo_live1011_test`) | refused, nothing created |
| `umucyo:adopt-baseline` on the live DB | refused |
| PHPUnit pointed at `umucyo_dev` | "Refused: tests must run on a *_test database" |

## 3. Test results (2026-12-04)

| Suite | Result |
|---|---|
| `php artisan test` (PHP 8.4.28, `umucyo_laravel_test`) | **13 passed, 35 assertions** (11 foundation tests + 2 stock examples) |
| Legacy suites on the isolated `umucyo_live1011_test`, PHP 8.2.12 | cross-tenant 36/37 (known C5), reference **92/92**, login 15/15, acceptance 31/31, render 8/8 |
| Same on PHP 8.4.28 | cross-tenant 36/37 (known C5), reference **92/92**, login 15/15, acceptance 31/31, render 8/8 |
| `scripts/lint.php` | unchanged: only the pre-existing `tests/_test_head3.php` error (lint does not scan `platform/`) |
| `scripts/verify-case-sensitive-paths.php` | passed |
| Legacy app (port 80) | login HTTP 200 |
| **Real `bar_management_db`** | row counts of all 31 tables identical to before B1 (1 138 rows); 31 tables; **no `migrations` table**; 76 FKs |
| **10.4 fallback** | last update still 2026-11-27 22:44:39 (untouched) |

The reference test regenerates `tests/reference/legacy_report_fingerprint.json` on every run.
After the run, the committed version was restored with `git checkout --` on that file only.
Only the timestamp had changed, the same as on 2026-11-28.

## 4. Incidents and findings

1. **The schema dump contained 32 `DROP TABLE IF EXISTS` statements, with foreign-key checks
   off.** Laravel loads the dump into any database where no migration has run. Against an
   unadopted database holding real tables, it would have replaced them. Fixed: the dump is
   cleaned automatically after every `schema:dump`, and `migrate` is refused on populated
   databases without the recorded baseline. Both are covered by tests.
2. **Laravel loads the dump when the `migrations` table is empty, not only when it is
   missing.** One `migrate` on `umucyo_dev`, run before the baseline row existed, tried to
   load the dump. Because the `DROP`s were already stripped, it **failed at the first
   `CREATE TABLE`** and changed no business table (verified: 1 138 rows, 76 FKs). Before
   loading, Laravel dropped the **empty `migrations` table** I had created minutes earlier
   in that copy. The guard now blocks this path.
3. In Laravel 13, `Schema::getTables()` lists the tables of **all** schemas on the server.
   Database-specific checks therefore use `information_schema` with the database name.

## 5. Changed and untracked files

| Path | State |
|---|---|
| `platform/` | new, 60 files to track (largest: `composer.lock` 312 KB); `vendor/`, `.env`, caches and logs are git-ignored by `platform/.gitignore` |
| `CLAUDE.md` | §2 line "Laravel is not installed" replaced by the B1 status |
| `PROJECT_STATUS.md` | B0 closed (from the checkpoint) + B1 status |
| `docs/reports/PROJECT_CHECKPOINT_2026-12-04.md` | new (checkpoint) |
| `docs/reports/B1_LARAVEL_FOUNDATION_REPORT.md` | new (this report) |

No legacy app file, protected file, `scripts/` or root `.htaccess` was changed. The secret
scan of the new files found nothing (the only `APP_KEY` is in the ignored `.env`).

## 6. Risks and open items

1. **Commit not done**: needs approval. `platform/composer.lock` pins the versions.
2. **Stock `App\Models\User`/`UserFactory`/`config/auth.php`** still describe Laravel's
   default `users` table, not the legacy one. They are replaced in B3; until then no route
   uses them.
3. **`schema:dump` and the schema load need `C:\xamp84\mysql\bin` on `PATH`** (documented
   in `platform/README.md`).
4. **MariaDB 10.11 is still not a Windows service** (it was down again today).
5. The B1 DB guards treat `bar_management_db` as off-limits. Cutover (adopting the real DB)
   needs its own approval and a deliberate change to the guard.
6. CI (`.github/workflows/quality.yml`) does not run the Laravel tests yet. That needs a
   MariaDB service in CI and is proposed for a later step.
7. Earlier open items are unchanged: C5, migration 004, the three unguarded legacy tests,
   off-machine backups, D-011, S3.

## 7. Not done (outside B1)

No model, business module, authentication or tenancy code. No Laravel table in any
database other than the two copies. No routing switch, no frontend, no commit, no push.

**Next actions requiring approval:**
1. Commit B1 (and the checkpoint docs) on `phase-4-b1-laravel-foundation`, push optional.
2. Start **B2 Models**: 31 Eloquent models with relationships matching the 76 FKs,
   `decimal` casts, `BelongsToOrganization` + global scope + `creating` hook, and model
   tests on `umucyo_laravel_test`.
