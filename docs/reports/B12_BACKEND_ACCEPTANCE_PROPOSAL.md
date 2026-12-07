# B12 – Backend acceptance: inspection and proposal

**Date:** 2026-12-07 · **Branch:** `phase-4-b1-laravel-foundation` (on top of `25892c7`)
· **Status:** proposal, **waiting for owner approval**. No code, no schema change and no commit
in this step.

Labels: **[V]** verified by a run or a query on 2026-12-07, **[R]** read from code or documents,
**[P]** proposal.

## 1. What B12 is

B12 closes the Laravel backend before any frontend work (D-019). The execution map
(`B2_B12_EXECUTION_MAP.md` §B12) and the B11 proposal (§12) give it four parts:

1. API documentation (OpenAPI) of every `/api/v1` endpoint;
2. a security review, including S9 from B10;
3. a full parity run of B4–B11 on PHP 8.2 and 8.4;
4. the list of open items.

It ends with **your acceptance of the backend**. Only after that does the frontend (F0–F8)
start, and every switch of a feature from legacy to Laravel still needs its own approval
(P-004/P-005).

## 2. Current state [V]

| Item | Fact |
|---|---|
| API routes | **100** under `/api/v1`: 86 tenant, 9 platform, 5 auth/health. By area: table-sessions 13, customers 9, cash 7, purchases 6, suppliers 6, products 5, categories 5, users 5, platform organizations 5, sales 4, auth 4, … |
| API documentation | None. No OpenAPI file and no package for it |
| Rate limits | `api` 60/min per user (else IP), applied to every API route; `platform` 30/min per platform administrator; login throttle (`LoginThrottle`) |
| Laravel suite | 206 passed, 7 skipped (on demand) |
| Parity references | 8 legacy reference scripts (master data, inventory and purchasing, money, sales, tables, reports and dashboard, sync, admin) plus the costing vectors, each with a committed fingerprint |
| Mass assignment | Every model has an explicit `$fillable` (B2 convention); no `$guarded = []` |
| Raw SQL | 74 `DB::raw` / `selectRaw` / `whereRaw` / `DB::select` / `DB::statement` calls in `platform/app`, not yet reviewed one by one |
| Web exposure | `platform/` is denied by the web server: `http://localhost/umucyo-bar/platform/public/api/v1/health` answers **403** |

## 3. Findings so far

| # | Finding | Evidence | Proposal |
|---|---|---|---|
| **S9** (from B10, made precise) | `offline.js` sends **one item per request** and calls `sync/data` again after each accepted item, so a synced item costs about **2 requests**. At 60/min, a queue of more than about 30 items hits the limit. The 429 answer has no `results`, so the client counts it as "no clear answer", and **after 3 such answers it marks the item `rejected`** ("needs attention"). The retries are immediate, so 3 answers in a row come quickly. Nothing is lost or duplicated; the user has to retry by hand | [R] `public/assets/js/offline.js:495-530`, `AppServiceProvider.php:139` | **Server side (B12):** a dedicated `sync` limiter for `sync/push` and `sync/data`, 300/min per user. **Client side (frontend phase, new item S10):** treat 429 like a network error (keep the item pending, wait `Retry-After`) |
| E1 | `CLAUDE.md` §2 still says "No other business endpoints exist yet (B9+)" | [R] | Update the text in B12: B9–B11 exist |
| E2 | `tests/_test_head*.php` (S0 leftovers, tracked) make `scripts/lint.php` report one parse error | [V] | Listed as open item; removing tracked files needs your approval |

## 4. OpenAPI [P]

- **One hand-written file** `docs/api/openapi.json` (OpenAPI 3.1). JSON, because a YAML parser
  is not installed and adding a package needs approval.
- For every endpoint: method and path, the ability (role) it needs, parameters and request
  body, the answers (200/201, 401, 403, 404, 419, 422, 429) with their shapes, and the
  legacy behaviour it matches. Shared schemas: money as a string with two decimals,
  pagination, error body.
- **Security schemes:** the Sanctum session cookie plus `X-XSRF-TOKEN` for the tenant API; the
  separate `platform` session for `/platform/*`.
- **A coverage test** (`tests/Feature/Api/OpenApiCoverageTest.php`) compares `route:list`
  with the file in both directions: every route is documented, and every documented path
  exists. It also checks that every documented ability matches the route's middleware.
- No documentation viewer is installed (no package). The file can be opened in any OpenAPI
  viewer.

## 5. Security review [P]

Every item is checked by reading the code **and** by an automated test where possible. The
results go into the B12 report.

| Area | Check | Automated |
|---|---|---|
| Authentication | Login, logout, session regeneration, deactivated user logged out, login throttle, the platform guard kept apart | Existing B3 tests, re-run |
| CSRF | Every state-changing route answers 419 without the token | **New:** loop over every POST/PUT/DELETE route |
| Authorization | Every tenant route (except auth and health) carries an ability; each role sees only its routes | **New:** route-inventory test (no route without `can:`), plus the role matrix |
| Tenancy | Every model with `organization_id` uses the organization scope; cross-tenant ids answer 404 | **New:** model-inventory test; existing cross-tenant tests |
| Data exposure | No answer contains `password_hash`, `remember_token`, or cost fields for cashiers | **New:** response scan over the feature tests' fixtures |
| SQL | The 74 raw SQL calls: every value is bound, none is concatenated from input | Code review, listed in the report |
| Mass assignment | No `organization_id` in `$fillable`, no `$guarded = []` | **New:** model-inventory test |
| Errors and logs | `APP_DEBUG=false` hides traces (production checklist); no secrets or passwords in logs | Code review plus one test with debug off |
| Rate limits | S9 (`sync` limiter); `api`, `platform`, login | **New:** a test that 301 sync requests in a minute are throttled and 300 are not |
| Dependencies | `composer audit` (read-only, installs nothing) | Run once, result in the report |
| Web exposure | `platform/` stays denied; the real DB stays refused by Laravel | Existing B1 guards, re-checked |

## 6. Full parity run [P]

- The 8 legacy reference scripts and the costing vectors on **PHP 8.2 and PHP 8.4**
  (`umucyo_live1011_test`), compared with the committed fingerprints. Only the `generated` and
  `php` fields may differ.
- The full Laravel suite, including the on-demand concurrency and benchmark tests.
- All legacy suites: lint, paths, cross-tenant, reference 92/92, login, acceptance, render,
  and the four legacy fix tests.
- **Real DB unchanged:** a read-only `CHECKSUM TABLE` and row counts of the 31 tables of
  `bar_management_db` before and after the run.

## 7. Open items list [P]

A new document, `docs/reports/BACKEND_OPEN_ITEMS.md`, with one row per item: where it was
found, why it waits, what it needs (approval, backup, schema change), and the phase it
belongs to. Known so far [R]:

| Item | Needs |
|---|---|
| Migration 004: global UNIQUE keys (categories, suppliers, `uq_area_name`, `uq_table_code`) and the global PUR/SUP/EXP sequences (B4, B5, T8, P-022, P-036) | Schema change, backup, approval |
| Strict SQL mode review (D-014, P-014) | Review, then approval |
| Test data classification and clean-up (P-008, D-011) | Separate approval |
| Purchase cancel does not reverse supplier payments (P-022, known business gap) | Business decision |
| S8 and S10 (`offline.js`) | Frontend phase |
| A2 `count_active_owners` unused (protected file) | Later approved clean-up |
| E2 `tests/_test_head*.php` | Approval to remove tracked files |
| `tests/browser/offline.spec.js` still points to `/bssbms3modn`; `tests/other_feature_test.php` is stale (S3) | Frontend phase |
| Invitations (P-055), organization settings beyond the name (P-057), restore/import (P-007) | Product decisions, schema change |
| Web routing between legacy and Laravel (P-004), deployment (P-003) | Cutover phase, separate approvals |

## 8. Deliverables

1. `docs/api/openapi.json` plus the coverage test.
2. The new security tests of §5 and the `sync` rate limiter (S9).
3. `docs/reports/B12_BACKEND_ACCEPTANCE_REPORT.md`: the security review, the full parity run
   with real results, and the risks.
4. `docs/reports/BACKEND_OPEN_ITEMS.md`.
5. Updates to `CLAUDE.md` §2 (E1), `PROJECT_STATUS.md` and `DECISIONS.md`.

Then **stop for your acceptance of the backend**. No schema change, no legacy code change, no
frontend, no commit without your request.

## 9. Questions for the owner

| # | Question | Recommendation |
|---|---|---|
| Q1 | OpenAPI as one hand-written `docs/api/openapi.json` with a coverage test, and no package | Yes |
| Q2 | The security review and the new tests of §5 | Yes |
| Q3 | S9: a dedicated `sync` limiter of 300/min per user on `sync/push` and `sync/data`; the client's 429 handling (S10) goes to the frontend phase | Yes |
| Q4 | The full parity run of §6, including the read-only check that the real DB is unchanged | Yes |
| Q5 | The open items list of §7, and the update of `CLAUDE.md` §2 | Yes |
