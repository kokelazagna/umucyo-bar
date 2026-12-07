# B12 – Backend acceptance: report

**Date:** 2026-12-07 · **Branch:** `phase-4-b1-laravel-foundation` (on top of `25892c7`)
· **Status:** built and tested on the copies, **backend accepted by the owner on 2026-12-07**
("Accept the backend", D-050, including Z1 and Z2).
Nothing committed or pushed.

Design: `docs/reports/B12_BACKEND_ACCEPTANCE_PROPOSAL.md`, approved 2026-12-07 ("Approve as
recommended", D-048, P-059…P-063). Labels: **[V]** verified by a run on 2026-12-07, **[R]** read
from code.

## 1. Summary

- **API documentation (P-059):** `docs/api/openapi.json` (OpenAPI 3.1) documents all **100
  operations on 77 paths**. Each operation lists its tag, summary, ability (`x-ability`),
  session scheme, path and query parameters, request body, and answers (200/201, 401, 403, 404,
  419, 422, 429). `tests/Feature/Api/OpenApiCoverageTest.php` keeps the file in step with the
  routes in both directions, checks every ability and path parameter, and resolves every `$ref`
  [V].
- **Sync rate limit (P-061, closes S9 on the server):** `sync/data` and `sync/push` have their own
  limiter, `sync`, of **300 per minute per user**. They are taken out of the 60/min API limit, so a
  synced item no longer uses the API budget [V].
- **Security review (P-060):** four new automated tests, the raw SQL review and `composer audit`.
  No vulnerability was found (§3).
- **Full parity run (P-062):** the 8 legacy references and the costing vectors give the same
  result on **PHP 8.2 and PHP 8.4**, and match the committed fingerprints. Only the `generated`
  and `php` fields differ [V].
- **Open items (P-063):** `docs/reports/BACKEND_OPEN_ITEMS.md` has 20 items, O1–O20.
  `CLAUDE.md` §2 now describes B9–B12.
- **No schema change, no legacy code change, no migration, no new package.**

## 2. Files

| File | Change |
|---|---|
| `docs/api/openapi.json` (new) | The API document. Written with a one-off helper from the route list and the request classes, then checked. The JSON file is the source of truth |
| `platform/app/Providers/AppServiceProvider.php` | `sync` limiter, 300/min per user (else IP) |
| `platform/routes/api.php` | The sync routes use `throttle:sync` instead of `throttle:api` |
| `platform/tests/Feature/Api/OpenApiCoverageTest.php` (new) | 3 tests |
| `platform/tests/Feature/Security/BackendSecurityTest.php` (new) | 4 tests |
| `CLAUDE.md` §2 | B9–B12 described |
| `docs/reports/BACKEND_OPEN_ITEMS.md` (new), this report, `DECISIONS.md`, `PROJECT_STATUS.md` | Documentation |

## 3. Security review [V]

| Area | Result | Evidence |
|---|---|---|
| Authentication | Session login, regeneration, deactivated users logged out, login throttle, and a separate platform guard: unchanged, tests green | B3 tests in the full suite |
| CSRF | **Every** POST/PUT/DELETE route (all write routes, tenant and platform) answers 419 without the token | `BackendSecurityTest::test_every_state_changing_route_needs_the_csrf_token` |
| Authorization | Every tenant route has `auth:sanctum` + `tenant` and a `can:` ability from `Abilities::MAP`, except 8 routes, each listed with its reason (the floor lists for every member, per-report checks, sync per item, `auth/me`). Platform routes have `auth:platform` + `platform.active` + `throttle:platform`. The test also fixes the route count at 100 | `test_every_route_sits_behind_its_guard_and_an_ability` |
| Tenancy | Every tenant model uses the organization scope; `organization_id` is never fillable; cross-tenant ids answer 404 | B2 `SchemaMappingTest`, `TenancyTest`; the cross-tenant tests of B4–B11 |
| Data exposure | `auth/me`, users, a user, the organization, `sync/data` and the audit log contain no `password_hash`, `remember_token`, `"password"` or bcrypt hash. Cost fields for cashiers: B7/B8 tests (P-030). The export leaves out hashes (B11) | `test_no_answer_carries_a_password_hash_or_token` |
| SQL | Of the raw SQL calls, every interpolated fragment comes from code: the period expressions of the grouped reports, the report sum expressions, the code column of `LegacyCodes`, and the export's allow-listed table and column names. The export's id lists are cast to integers. Every value from a request is bound | Code review of `platform/app` |
| Mass assignment | Explicit `$fillable` on every model, no `$guarded = []` | B2 `SchemaMappingTest` |
| Errors and logs | With debug off, a server error answers without internals (B1 test). Only 2 log calls: a sync item failure (key, type, exception) and an audit write failure. Neither logs a password | `ApiHardeningTest`; code review |
| Rate limits | API 60/min, sync 300/min with its own bucket, platform 30/min, login throttle | `test_sync_has_its_own_limit_of_300_per_minute_and_leaves_the_api_limit_alone`, `ApiHardeningTest` |
| Dependencies | `composer audit`: **no security vulnerability advisories** | Run 2026-12-07 |
| Web exposure | `platform/` answers 403 on the web server; Laravel refuses the real database | `curl` on 2026-12-07; B1 `DatabaseGuardTest` |

## 4. Test results (2026-12-07) [V]

### Laravel (`umucyo_laravel_test`, with `RUN_CONCURRENCY=1` and `RUN_BENCHMARK=1`)

| Run | Result |
|---|---|
| Full suite | **219 passed, 1 skipped, 26,582 assertions**, 306 s (B11 without the on-demand tests: 206 passed, 7 skipped) |
| New in B12 | `OpenApiCoverageTest` 3 passed, `BackendSecurityTest` 4 passed |
| On-demand tests (now run) | concurrency of sales, tables, sync and admin: passed; B9 reports benchmark (110,000 sales seeded): passed; B11 export benchmark: 550,010 rows in **11.4 s**, 4.0 MB peak (B11 run: 26.1 s) |
| The 1 skip | `DatabaseGuardTest`: "migrate is refused on a populated copy without the baseline" is skipped because `umucyo_live1011_test` already has a Laravel `migrations` table, so it is no longer an unadopted copy to probe. This depends on the copy, not on B12; the other database guard tests passed |

### Legacy references (`umucyo_live1011_test`)

| Reference | PHP 8.2.12 | PHP 8.4.28 |
|---|---|---|
| master data, inventory and purchasing, money, sales, tables, reports and dashboard, sync, admin (8 fingerprints) | same as committed | same as committed |
| costing vectors (6,000) | same | same |

The committed fingerprint files were put back after the run; the only working-tree change in
`tests/reference/` is still the line-ending change of `legacy_report_fingerprint.json` (O14).

### Legacy suites (`umucyo_live1011_test`, PHP 8.2)

| Test | Result |
|---|---|
| `scripts/lint.php` | 1 error, `tests/_test_head3.php` (O12, known since the system audit) |
| `scripts/verify-case-sensitive-paths.php` | passed |
| `tests/cross_tenant_test.php` | 42 passed, 0 known, 0 new |
| `tests/legacy_reference_test.php` | 92 / 92 |
| `tests/console_login_test.php` | 15 / 15 |
| `tests/acceptance.php` | 31 / 31 |
| `tests/render.php` | all screens clean |
| `legacy_tables_fixes_test` / `legacy_reports_fixes_test` / `legacy_sync_fixes_test` / `legacy_admin_fixes_test` | 20 / 36 / 28 / 22, all passed. The reports test adds checks for each organization with voided lines in the copy, so its count grows with the copy (31 at B11) |

### Real database

A read-only `CHECKSUM TABLE … EXTENDED` of all **31 tables** of `bar_management_db` before and after the whole run: **identical**. Nothing in B12 wrote to the real database.

## 5. Differences from the proposal

| # | Difference | Why |
|---|---|---|
| Z1 | The OpenAPI file was produced with a one-off helper script (not kept in the repository) from the route list and the request classes, then checked by hand and by the coverage test | 100 operations; the script avoided copy errors. The JSON is maintained by hand from now on |
| Z2 | The planned "301 sync requests" test sends 300 requests, then checks that the 301st `push` and a `data` request both get 429, and that 59 normal API requests still pass | Same purpose, and it also shows the two buckets are separate |

## 6. What acceptance means

When you accept the backend (D-019), the frontend phase F0–F8 may start. Each switch of a
feature from the legacy app to Laravel still needs its own approval (P-004/P-005). The items of
`BACKEND_OPEN_ITEMS.md` keep their own approvals.

## 7. Not included

Commits, push, merge, PR, deployment, frontend, legacy code changes, any schema change.
