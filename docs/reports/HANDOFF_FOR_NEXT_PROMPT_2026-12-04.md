# Umucyo Bar – status handoff (for writing the next prompt)

> **Superseded** by `HANDOFF_FOR_B7_PROMPT_2026-12-04.md` (after B6 was committed).

**Date:** 2026-12-04, after B5. Paste this whole file into ChatGPT and ask it to write the
next prompt for Claude Code.

## 1. Project in one paragraph

Umucyo Bar BSSBMS is a bar/restaurant management system: POS, table tabs, stock,
purchases, cash sessions, customer debts, expenses, reports, offline PWA and
multi-organization. It runs in Rwanda (Africa/Kigali, RWF).

The working system is a **legacy functions-only PHP app**. It is being migrated gradually
to **Laravel 13 (PHP 8.4, MariaDB 10.11)** in `platform/`, **backend first** (B0–B12),
then frontend (F0–F8) (D-019).

The legacy app stays the only writer and the fallback. Laravel is **not user-facing** and
runs only on database copies (`umucyo_dev`, `umucyo_laravel_test`). The live database
`bar_management_db` is refused in Laravel code.

## 2. Git state

- Branch `phase-4-b1-laravel-foundation`.
- Commits:
  - `8ada056` B0 (pushed);
  - `1766408` B1 + B1.1 (pushed);
  - `05d29fc` B2 (local, not pushed);
  - `e88d14e` B3 (local, not pushed).
- B4 `eaee0ca`, B5 `f41394c`, legacy fixes `a097e81` and B6 `cb5918b`: committed locally on owner approval, **not pushed**.
- `master` is untouched at `5bdf5ce`. No merge, no PR.

## 3. Phase checklist

| Phase | Status |
|---|---|
| B0 prerequisites | Done, committed |
| B1 + B1.1 Laravel foundation | Done, committed and pushed |
| B2 Eloquent models | Done, committed locally |
| B3 Identity & tenancy (memberships, session login, role matrix, SUPER_ADMIN guard) | Done, committed locally |
| **B4 Master data API** | **Done, committed `eaee0ca` (not pushed).** Report: `docs/reports/B4_MASTER_DATA_REPORT.md` |
| **B5 Inventory & purchasing** | **Done, accepted by the owner, committed `f41394c` (not pushed).** Report: `docs/reports/B5_INVENTORY_PURCHASING_REPORT.md` |
| **B6 Money** | **Built, tested, accepted and committed 2026-12-04** (`cb5918b`; legacy fixes `a097e81`; not pushed). Report: `docs/reports/B6_MONEY_REPORT.md` |
| B7–B12 | Not started |
| F0–F8 frontend | Not allowed before B12 owner acceptance |

### What B4 delivered

- **23 endpoints under `/api/v1`:** categories, products with selling units, unit conversion
  and price history, suppliers (with history), customers.
  - Session + `tenant` middleware on every endpoint.
  - The role is checked before validation (legacy `require_role`).
  - Policies check ownership; another organization's ids answer 404.
  - Form Requests use the **legacy messages word for word**.
  - Actions run in one transaction each, with `FOR UPDATE`.
  - Legacy audit actions and wording.
  - Codes PRD-/SUP-/CUS-#### come from the same **global** sequence as legacy (global
    UNIQUE keys until migration 004).
- **Parity harness (new, reusable for B5+):**
  - `tests/parity/master_data_scenario.json` (46 steps, 4 roles);
  - `tests/legacy_master_data_reference.php` runs the **real legacy controllers** (one child
    process per action, `tests/parity/legacy_action_runner.php`) in a fresh organization on
    `umucyo_live1011_test` and writes `tests/reference/legacy_master_data_fingerprint.json`;
  - the Laravel `MasterDataParityTest` replays the scenario through the API.

  **Result: 46/46 steps and 7/7 end-state tables identical.** PHP 8.2 and 8.4 give the same
  legacy output.
- **Tests:** Laravel 109 passed, 1 known skip. They include cross-tenant tests for every
  endpoint, all 4 roles on all endpoints, rollback on failure, the append-only price
  history, and stock/avg_cost never touched. Legacy suites are unchanged: reference 92/92,
  acceptance 31/31, login 15/15, cross-tenant 36/37 (known C5), render clean.
- **No database change.** The real DB is unchanged (1,138 rows, column MD5 `977df49d…`). The
  10.4 fallback is untouched.
- **Role matrix:** `customers.credit => ['manager']` was added. It copies the existing legacy
  check (`customer_controller.php:161`, only a manager or owner sets the credit limit and
  status). No permission changed.
- **5 deliberate differences** from legacy, all safer and none touching money or stock (report §3):
  1. an unknown status is stored as `active` instead of an empty enum value;
  2. a category name taken in another organization gives a clean 422 instead of legacy's
     false success;
  3. a foreign unit id gives 422 instead of being silently skipped;
  4. a missing unit gives 404;
  5. row locks on product and customer updates.

### Found during B4 (needs an owner decision before B6)

The **legacy customer statement is broken**: `customer_controller.php:96-131` loops over the
paged result array instead of its rows, so the ledger and the credit-sales table are wrong.
The statement was not ported. The intended behaviour must be confirmed before B6
(debts/payments).

### What B5 delivered

- **8 endpoints:** `/stock/movements`, `/stock/adjustments` (list, create), `/purchases` (list,
  create, show, confirm, cancel). Services `Money` (bcmath), `CostingService`, `StockLedger`.
- **Parity with the real legacy controllers:** 48/48 steps, 7/7 tables, supplier history
  (PHP 8.2 = 8.4). The WAC equals the legacy PHP 8.2 results on 6,000 recorded vectors.
- **Laravel 125 passed, 1 skip.** Legacy suites are unchanged. No DB change.
- **Boundary:** no money movement in B5. `PayPurchase` and "amount paid now" (all methods) move to
  the start of B6, on the real `CashLedger`.
- **Found:**
  1. legacy stock adjustments crash (`stock_controller.php` misses `sale_model.php`);
  2. legacy purchase cancel crashes (`purchase_controller.php` misses `supplier_validator.php`);
  3. PHP 8.4 rounds the legacy float costs differently from PHP 8.2 on edge values.

  Seven safer deliberate differences are listed in the B5 report §3.

### Pending owner items

**Update (later on 2026-12-04):** items 3–5 were decided ("Approve as recommended", D-026, P-019…P-026) and B6 was built. B6 accepted by the owner ("Accept B6", incl. M9). Committed: `a097e81`, `cb5918b`. Still open: push B2–B6 (O-12).


1. ~~Accept B5~~ (accepted). ~~Commit B4 and B5~~ (done: `eaee0ca`, `f41394c`).
2. Push B2 + B3 (+ B4 + B5): needs approval.
3. **Decide the legacy crash fixes:** one `require_once` line each in `stock_controller.php` and
   `purchase_controller.php`. They are not protected files, but this is a legacy change.
4. Confirm that non-cash supplier payments also wait for B6. Keep PHP 8.2 as the only legacy
   writer.
5. Before B6: the customer statement behaviour.
6. Optional clean-ups (each needs approval):
   - `umucyo_b3_restorecheck_test`;
   - two leftover Laravel `migrations` tables;
   - nine "Parity Org" test organizations (39–43, 50–53) in `umucyo_live1011_test`, a
     disposable test copy.
7. Optional: register MariaDB 10.11 as a Windows service.

## 4. The next feature: B6 – Money

Source: the `docs/reports/B2_B12_EXECUTION_MAP.md` B6 card;
`docs/architecture/BUSINESS_LOGIC_CATALOG.md` W8, W18–W21.

- **Start:** `CashLedger` (one open session per organization, summary, transactions), then W8
  `PayPurchase` and the purchase amount paid at creation (B5 report §5), then cash
  sessions/reconciliation, expenses, debts & payments.
- **Owner decision first:** the intended customer statement (B4 report §5).
- **Harness:** reuse `tests/parity/legacy_action_runner.php` (with `preload` if a controller
  misses an include) and the B5 scenario pattern. Generate references on **PHP 8.2**.
- **Expected stopping point:** B6 report, docs updated, stop for review.

The next prompt should:

1. say whether to push B2–B5;
2. decide the two legacy crash fixes and the customer statement behaviour;
3. approve the B6 start (CashLedger first, then supplier payments);
4. ask Claude Code to read the legacy cash, expense and debt code first, then propose the B6
   endpoints and parity scenario, then implement and test.

## 5. Rules the next prompt must keep (project rulebook `CLAUDE.md`)

- No commit, push, merge, PR or deployment without explicit owner approval.
- No changes to the live `bar_management_db` and none to the frozen MariaDB 10.4 fallback.
  Migrations are additive and run on the copies only, each with approval plus a verified
  backup. Never `migrate:fresh`, `db:wipe`, `DROP` or `TRUNCATE` of business tables, or
  seeders on real data.
- Tenant context only from the authenticated session, never from request input. Every
  tenant change gets a cross-tenant test.
- Never change business rules or financial calculations silently. Ledgers are append-only;
  financial records are cancelled, never deleted.
- Protected legacy files (`.htaccess`, `dev_router.php`, `app/Helpers/tenant_context.php`,
  `app/Middleware/auth.php`, `app/Models/stock_model.php`, `app/Models/user_model.php`)
  only change with approval.
- No frontend work before B12 backend acceptance.
- Report only real test results. Stop at each phase boundary when an owner decision is
  needed.
- Never expose `.env`, credentials, backups or database dumps.
