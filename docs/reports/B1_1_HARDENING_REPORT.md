# B1.1 – Foundation Hardening Report

**Date:** 2026-12-04
**Approval:** owner, "B1.1 before commit". Scope: `B1_FINAL_REVIEW_2026-12-04.md` §7–§10
(B2.0).
**Branch:** `phase-4-b1-laravel-foundation`
**Status:** done and tested, **not committed**. B1 and B1.1 are to be committed together
on approval.

Labels: **[V]** verified by command.

## 1. Changes (all in `platform/`, plus docs)

| Gap (review §) | Fix |
|---|---|
| **S1 guard bypass** | `AppServiceProvider` now checks the **actual** database of every new connection (`ConnectionEstablished` → `SELECT DATABASE()`), purges and refuses a forbidden one. The command guard checks both the configured and the actual database; `umucyo:adopt-baseline` is guarded too |
| **S12 SQL mode** (D-014) | `config/database.php`: `strict => false`, `modes = NO_ZERO_IN_DATE, NO_ZERO_DATE, NO_ENGINE_SUBSTITUTION` (= server). Session `sql_mode` now equals `@@GLOBAL.sql_mode` [V] |
| **S13 DB time zone** | `timezone => env('DB_TIMEZONE', '+02:00')`: session `time_zone` `+02:00`, DB `NOW()` = PHP Kigali time [V] |
| S2 API errors | `shouldRenderJsonWhen`: `api/*` always JSON (404, 405, 500 without details when debug is off) |
| Guest handling (found by the new tests) | `redirectGuestsTo(null)`: an unauthenticated API call used to end in a **500** ("Route [login] not defined") for browser `Accept` headers; it now returns **401 JSON** |
| S3 headers | New `App\Http\Middleware\SecurityHeaders` (global): `nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy`, strict CSP, HSTS only on HTTPS in production; removes `X-Powered-By` |
| S4 throttle | `throttleApi()` with limiter `api` = 60/min per user or IP |
| S5 session | `SESSION_LIFETIME=30` (`.env`, `.env.example`, config default) = legacy 1800 s |
| S7 + P-011 | Removed the welcome route/view, Tailwind (`tailwindcss`, `@tailwindcss/vite`) and axios; `vite.config.js`, `app.css` and `app.js` are now minimal placeholders for F0. Kept: `vite`, `laravel-vite-plugin`, `concurrently` (never installed: no `node_modules`) |
| Tests | Removed the two stock example tests; added `Unit/DatabaseGuardRulesTest` (3), `Feature/DatabaseGuardTest` (6), `Feature/ApiHardeningTest` (9) and a web-denial HTTP test in `FoundationTest`. `TestCase` re-enables Laravel's command events (see §3) |
| Docs | `DATABASE_ADOPTION_PLAN.md`: header, **§2 regenerated from the live schema** (31 tables, all 76 FKs, uniques, timestamps, decimals), §4 marked applied, §5 as built, §6 implementation note. `TESTING_STRATEGY.md` §2: `umucyo_laravel_test`, no `RefreshDatabase`. `platform/README.md` guard table. This report |

`DECISIONS.md` is unchanged. P-014 (SQL mode), P-015 (test DB conventions) and P-016
(drivers) remain **proposals** awaiting the owner (review §11). The SQL-mode setting
implements the already-approved rule in `DATABASE_ADOPTION_PLAN.md` §6.

## 2. Test results (2026-12-04)

| Suite | Result |
|---|---|
| `php artisan test` (PHP 8.4.28, `umucyo_laravel_test`) | **27 passed, 1 skipped, 152 assertions** [V] |
| Pint (`--test` on app, tests, routes, migrations, bootstrap) | passed [V] |
| Legacy suites, isolated `umucyo_live1011_test`, PHP 8.2.12 and 8.4.28 | cross-tenant 36/37 (known C5), reference **92/92**, login 15/15, acceptance 31/31, render 8/8 [V]. The fingerprint was regenerated with identical reports, then restored, and the working tree is clean |
| `scripts/lint.php` / path check | unchanged (pre-existing `tests/_test_head3.php` error) / passed [V] |
| CLI guard checks (never against the live DB) | `DB_URL` → `test` schema + `migrate`: "Refused: 'migrate' would reach 'test'…"; `migrate:fresh`, `db:wipe` prohibited; `migrate` on `umucyo_dev`: "Nothing to migrate" [V] |
| Real `bar_management_db` | row counts unchanged (1 138), 31 tables, no `migrations` table [V] |
| 10.4 fallback | last update 2026-11-27 22:44:39 [V] |
| Legacy app | login HTTP 200 [V] |

**Skipped:** `migrate is refused on a populated copy without the baseline`. The copy it uses
now has a `migrations` table (§3). The same refusal was proven on that copy in B1, before
the incident.

**Not automated (known limits):**
- **CSRF:** Laravel skips CSRF verification while unit tests run, and no state-changing
  route exists yet. It is tested with the first POST route in B3.
- **Live-database refusal via `DB_URL`:** proven with the harmless `test` schema as the
  forbidden name (same code path). A direct check against the live database was
  **blocked by the safety classifier**, which was correct. It needs an explicit owner
  decision and is not required.

## 3. Incident during B1.1 (isolated databases only)

The first run of the new guard tests revealed that **Laravel does not fire
`CommandStarting` while PHPUnit runs** (`Foundation\Console\Kernel`:
`if (! runningUnitTests()) rerouteSymfonyCommandEvents()`). The command guard therefore
works on the real CLI (proven in B1 and again today) but was **inactive inside tests**.
Two tests consequently ran `migrate` on probe connections:

| Database | Effect [V] |
|---|---|
| `test` (MariaDB's default empty scratch schema) | an empty Laravel `migrations` table was created (13:38:06) |
| `umucyo_live1011_test` (isolated copy used by the legacy suites) | a Laravel `migrations` table with the baseline row (13:38:07). The baseline is a no-op, so **no business table was created or changed**. The legacy suites still pass on it (above) |
| `bar_management_db`, the 10.4 fallback, `umucyo_dev`, `umucyo_laravel_test` | not affected [V] |

**Fix:** `tests/TestCase.php` now enables the command events, so the same guard protects
`$this->artisan()`. After the fix, the guard tests pass and no further `migrations` table
was created (same creation times) [V].

**Clean-up not done (needs approval):** dropping the two artifact `migrations` tables
(`test.migrations`, empty, and `umucyo_live1011_test.migrations`, 1 row). Both are
Laravel-owned, non-business tables in isolated databases. Leaving them is harmless, but
one guard test stays skipped until the copy is clean.

## 4. Files (uncommitted)

- **New in `platform/`:**
  - `app/Http/Middleware/SecurityHeaders.php`;
  - `tests/Unit/DatabaseGuardRulesTest.php`;
  - `tests/Feature/DatabaseGuardTest.php`;
  - `tests/Feature/ApiHardeningTest.php`;
  - `resources/views/.gitkeep`.
- **Removed from the B1 skeleton:**
  - `resources/views/welcome.blade.php`;
  - `resources/js/bootstrap.js`;
  - `tests/Unit/ExampleTest.php`;
  - `tests/Feature/ExampleTest.php`.
- **Changed:**
  - `app/Providers/AppServiceProvider.php`, `bootstrap/app.php`, `config/database.php`,
    `config/session.php`;
  - `.env.example` (and the ignored `.env`);
  - `routes/web.php`;
  - `package.json`, `vite.config.js`, `resources/css/app.css`, `resources/js/app.js`;
  - `tests/TestCase.php`, `tests/Feature/FoundationTest.php`;
  - `README.md`.
- **Docs:**
  - `docs/migration/DATABASE_ADOPTION_PLAN.md`;
  - `docs/operations/TESTING_STRATEGY.md`;
  - `PROJECT_STATUS.md`, `CLAUDE.md` (§2 line);
  - this report.

No legacy app file, protected file, `scripts/` or root `.htaccess` changed.

## 5. Proposed commit (B1 + B1.1 together, on approval)

Stage by name: `CLAUDE.md`, `PROJECT_STATUS.md`, `docs/migration/DATABASE_ADOPTION_PLAN.md`,
`docs/operations/TESTING_STRATEGY.md`, the four `docs/reports/` files
(`PROJECT_CHECKPOINT_2026-12-04`, `B1_LARAVEL_FOUNDATION_REPORT`, `B1_FINAL_REVIEW_2026-12-04`,
`B1_1_HARDENING_REPORT`) and `platform/`.

```text
B1: Laravel 13 foundation in platform/ with hardened DB safety guards

- Laravel 13.45.0 + Sanctum 4.5 on PHP 8.4 in platform/, web-denied by
  platform/.htaccess; /api/v1 prefix with statefulApi() (Sanctum session
  cookies, D-020); only GET /api/v1/health.
- Baseline 0001_01_01_000000_adopt_existing_schema adopts the 31 legacy
  tables (76 FKs) without creating or changing any; umucyo:adopt-baseline
  records it on copies; schema dump without DROP statements.
- DB guards: live bar_management_db refused by its actual connected name
  (covers DB_URL and runtime switches); migrate/seed/schema:dump only on
  umucyo_dev or *_test; destructive commands prohibited; migrate refused on
  populated databases without the baseline; tests forced to
  umucyo_laravel_test, with command events enabled under PHPUnit.
- Connection matches the server sql_mode (D-014) and uses +02:00; 30-minute
  sessions; JSON-only API errors and 401 for guests; security headers;
  60 requests/minute throttle. Welcome page and Tailwind scaffold removed
  (P-011).
- 27 Laravel tests pass (1 skipped); legacy suites unchanged (reference
  92/92). The real database and the 10.4 fallback are untouched.
- Docs: B1 reports, final review, B1.1 report, checkpoint, regenerated
  database adoption plan §2, testing strategy, CLAUDE.md, PROJECT_STATUS.md.

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
```

## 6. Approvals now required

1. **Commit** B1 + B1.1 (message above). Push is separate.
2. **Clean-up** of the two artifact `migrations` tables in `test` and
   `umucyo_live1011_test` (§3), or leave them.
3. **Decisions P-014, P-015 and P-016** (review §11) to be recorded in `DECISIONS.md`.
4. **B2 start** (review §10), after 1.
