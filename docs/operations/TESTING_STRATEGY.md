# Testing Strategy

**Status: Proposal (2026-11-27).** Rule: report real results only; untested means "not run".

## 1. Current state [V audit]

- `scripts/lint.php` fails on a debug file (`tests/_test_head3.php`).
  `verify-case-sensitive-paths.php` passes.
- CLI tests (`render`, `console_login_test`, `cross_tenant_test`, `other_feature_test`,
  `acceptance`) run against the real DB. `cross_tenant_test.php` is broken (:128).
- `tests/browser/offline.spec.js` is a Node script with a stale `BASE`.
- CI runs only lint and the path check.

## 2. Databases

| DB | Purpose |
|---|---|
| `bar_management_db` | Real local data. **Tests never touch it** |
| `umucyo_laravel_test` | **Laravel tests (as built in B1, 2026-12-04; replaces the planned `umucyo_test`).** Empty DB loaded from `platform/database/schema/mariadb-schema.sql` by `migrate`. `phpunit.xml` forces it (`force="true"`), and `tests/TestCase.php` refuses any connection whose `SELECT DATABASE()` is not `*_test`. **`RefreshDatabase` is not used**: `migrate:fresh` is prohibited everywhere. Tests create their own fixtures inside `DatabaseTransactions` (pending owner decision P-015, `docs/reports/B1_FINAL_REVIEW_2026-12-04.md` §11) |
| `umucyo_dev` | Laravel local development copy (restored from a verified dump, baseline adopted). Never used by automated tests |
| `umucyo_live1011_test` | Isolated copy used by the **legacy** CLI suites (`CLAUDE.md` §14) |
| `umucyo_parity_legacy` / `umucyo_parity_laravel` | Two identical restores used by the parity harness |

## 3. Test layers [R]

| Layer | Tooling | Scope |
|---|---|---|
| Unit | PHPUnit | `Money`, `CostingService` (weighted average, cancel reversal), `CashLedger::summary`, unit conversion, receipt numbering |
| Feature | PHPUnit HTTP tests | Every route: validation, roles (Gate matrix), happy path, business-rule errors |
| Tenancy | PHPUnit (`tests/Tenancy`) | For every model/route: organization A cannot read, update, cancel, pay, export or sync organization B data. Mass assignment of `organization_id` is ignored. Jobs carry the tenant |
| Financial correctness | PHPUnit fixtures | Worked examples: sales with discount/split/credit, cancellation, purchase confirm/cancel, cash close variance, debt allocation, all 14 reports |
| Parity | Custom harness (`tests/Parity`) | The same scenario run through legacy functions (CLI, parity DB 1) and Laravel Actions (parity DB 2); compare the resulting rows (excluding ids/timestamps) and report totals |
| Duplicate prevention | Feature + browser | POS token reuse → 409; double click; offline `client_id` replay → `duplicate`, no new rows |
| Browser | Playwright (`@playwright/test`, approved dev dependency) | Login, POS sale, table round/settle, cash close, purchase confirm, offline suite (migrated from `offline.spec.js`) |
| Responsive | Playwright projects | 320, 375, 390, 768, 1024, 1280, 1440, 1920 px: no horizontal overflow (`scrollWidth ≤ innerWidth`), screenshots |
| Accessibility | `@axe-core/playwright` (approval) + keyboard walkthrough | WCAG 2.2 AA rules; focus order; both themes |
| Security | Feature tests | Throttle, CSRF, headers, exposed paths, policy denials |

## 4. CI (GitHub Actions, free tier)

Jobs: lint (legacy + Laravel `pint --test`), path check, `composer audit`, PHPUnit with a
MariaDB 10.11 service container, Playwright on pull requests touching UI. Merge
requires everything to be green (owner approves merges).

## 5. Acceptance per module (exit criteria)

Parity harness green, tenancy suite green, feature tests green, browser happy path
green at 3 representative widths, a manual UAT checklist signed by the owner, and the
reconciliation report clean after one week of use.
