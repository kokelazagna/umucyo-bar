---
name: testing-qa
description: Plan, run and honestly report tests for Umucyo Bar BSSBMS – existing lint/path checks and CLI tests, cross-tenant and offline tests, plus new Laravel feature/integration, security, financial-parity, browser, responsive and accessibility tests. Use when asked to test, verify, QA or check for regressions, before claiming a change works, before switching a feature from legacy to Laravel, and before any deployment.
---

# Testing and QA

## Purpose

Give the owner evidence, not assumptions, that changes work and nothing broke.

## When to use

- After every change, before reporting it as done.
- Before switching a feature to Laravel (parity) and before deployment readiness.
- When asked for a test plan or QA review.

## Workflow

1. **Scope**: `git diff --stat`, then map the changed files to features, risks and tests.
2. **Preconditions**: PHP version, MySQL running, which database `.env` points to (it
   must be local/test), migrations applied (`schema_migrations`), test users present.
3. **Run** in order: static checks → CLI tests → Laravel tests (once present) → browser
   tests.
4. **Add tests** for the change:
   - Regression: the old behaviour still holds.
   - Functional: valid and invalid input.
   - Security: missing CSRF rejected; wrong role refused; another organization's id →
     not found/403.
   - Financial correctness and parity: worked examples (totals, discounts, split
     payments, credit, weighted-average cost, cash expected, stock after); legacy and
     Laravel give identical results.
   - Duplicate prevention: double submit online; the same `client_id` offline.
   - Browser: the main flows in a real browser. Responsive at 320/375/390/768/1024/1280/
     1440/1920 px with no unintended horizontal overflow. Accessibility (axe-core +
     keyboard walkthrough).
5. **Failures**: capture the output, locate the cause, and say whether it pre-exists
   (read the code or compare with `git show HEAD:<file>`). Never stash, reset or clean
   the tree to find out.

## Project-specific requirements

| Level | Command (project root) | Needs |
|---|---|---|
| Lint | `C:\xampp\php\php.exe scripts\lint.php` | PHP |
| Case-sensitive paths | `C:\xampp\php\php.exe scripts\verify-case-sensitive-paths.php` | PHP |
| Render all screens | `C:\xampp\php\php.exe tests\render.php` | PHP + MySQL |
| Login | `C:\xampp\php\php.exe tests\console_login_test.php` | PHP + MySQL |
| Cross-tenant | `C:\xampp\php\php.exe tests\cross_tenant_test.php` | PHP + MySQL + migrations |
| Features | `C:\xampp\php\php.exe tests\other_feature_test.php` | PHP + MySQL |
| Acceptance | `C:\xampp\php\php.exe tests\acceptance.php` | PHP + MySQL |
| Offline browser | `node offline.spec.js` in `tests/browser/` | Node 18+, `playwright`, `mysql2`, test user, correct `BASE` |
| Laravel (future) | `php artisan test` | approved Laravel install, test database |
| Manual | `docs/TESTING_CHECKLIST.md`, `docs/DEMO_SCRIPT.md` | browser |

Known facts:
- The login test file is lowercase (`console_login_test.php`).
- `offline.spec.js` is a plain Node script (not `npx playwright test`), and its `BASE`
  is `http://localhost/bssbms3modn`, which is stale for this checkout.
- `tests/_debug_*.php` are debug scripts, not tests (`tests/_test_head*.php` were removed on 2026-12-18).
- CI runs only lint and path checks.

## Safety restrictions

- CLI and browser tests write to the database configured in `.env`. Run them only
  against a local/test database, and ask if that is unclear.
- Laravel tests must use a dedicated test database. Never use `RefreshDatabase` against
  `bar_management_db`.
- Don't change application code to make a test pass without telling the owner.
- Installing test tooling (npm/Composer packages) needs owner approval.

## Verification

- Every reported result comes from a command that actually ran in this session.
- Skipped or blocked tests are listed with the reason. "Should pass" is never a result.

## Deliverables

- A test plan (what, why, level), and a results table (test, command, status, evidence).
- Responsive/accessibility findings with screenshots where relevant.
- Defects with file:line and reproduction steps. Assumptions are clearly marked.
