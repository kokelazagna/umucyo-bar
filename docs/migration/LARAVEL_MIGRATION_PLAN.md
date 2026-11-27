# Laravel Migration Plan

**Status: Proposal (2026-11-27) – awaiting owner approval.** Nothing is installed.
Related: `DATABASE_ADOPTION_PLAN.md`, `FEATURE_PARITY_MATRIX.md`, `ROLLBACK_PLAN.md`.

## 1. Principles

1. The legacy app is the reference and the fallback until each feature passes
   verification.
2. **One authoritative writer per workflow.** A module's write routes are served by
   either the legacy app or Laravel, never both. The switch is a routing rule plus a
   feature flag (`config/modules.php`), recorded in `FEATURE_PARITY_MATRIX.md`.
3. One module group per stage, on its own branch, with tests, a reviewed diff, docs and
   owner approval.
4. Behaviour changes are explicit decisions in `DECISIONS.md`, never side effects.
5. Visual redesign comes after the functional port of the same screen (separate change).

## 2. Stages

| Stage | Scope | Entry criteria | Exit criteria | Est. days [A] |
|---|---|---|---|---|
| **S0** Safety | Deny web access to `tests/`, `scripts/`, `database/`, `storage/`, `app/`, dotfiles; CLI guards; `.gitattributes *.sql eol=lf` (or normalized checksums); verified DB backup and restore drill; repair `cross_tenant_test.php` | Owner approval (P-003) | Exposed paths return 403/404; `scripts/migrate.php` runs; backup restore-tested | 1–2 |
| **S1** Tenant correctness (legacy) | `organization_id` on every insert (audit C1); scope the dashboard, reports, tables, cash, debts, settings and sync snapshot (C4); organization check at login (H4); interim backup restriction (C5) | S0 done | Cross-tenant suite green for every module; acceptance and offline tests green on a test DB | 4–6 |
| **S2** Schema hardening | Migration 003 (`DATABASE_ADOPTION_PLAN.md` §4) | S1 deployed locally; backup verified | No NULL org rows; NOT NULL + FK on the 14 tables; scoped uniques present; legacy tests green | 2–3 |
| **E** Environment | XAMPP 8.4.28 side by side; DB moved to MariaDB 10.11 via dump/restore (P-002) | S2 done | Legacy runs on PHP 8.4/MariaDB 10.11; all tests green | 1–2 |
| **L0** Platform | `platform/` skeleton, baseline schema, Eloquent models for all 31 tables, TenantContext/scope/policies, membership table (P-006), Laravel login + handoff bridge (P-005), app shell + design tokens + core components, health endpoint, CI | E done | Login, switcher and empty shell work; tenancy unit tests green; legacy unaffected | 8–12 |
| **L1** Master data | Categories, suppliers, products + units, unit conversion/price history | L0 | Parity + tenancy tests; switch the routes; 1 week of observation | 5–8 |
| **L2** Purchasing & stock | Purchases (draft/confirm/cancel/pay), stock adjustments, movements, stock list | L1 | Weighted-average and stock parity on fixtures | 5–8 |
| **L3** Customers, debts, expenses | Customers, statements, debt payments, expenses + categories | L2 | Debt allocation parity | 4–6 |
| **L4** Cash | Sessions, movements, close/reconcile | L3 | Expected/variance parity | 3–5 |
| **L5** POS & sales | POS UI (touch-first), checkout, receipts, sales history, cancellation | L4 | Sale/cancel parity incl. credit, split payments, duplicate guard | 6–10 |
| **L6** Tables & tabs | Areas/tables, sessions, draft rounds, serve, void, settle, transfer, merge | L5 | Exactly-once stock on serve; tab parity | 6–10 |
| **L7** Reports & dashboard | 14 reports, exports, print layouts, dashboard metrics | L6 | Every report equals the legacy output on the same data | 5–8 |
| **L8** Offline & PWA | Service worker, IndexedDB, queue, `sync/data`, `sync/push` with the same contract and `sync_log` | L7 | Playwright offline suite green; duplicate = no-op; queued legacy items still accepted | 5–8 |
| **L9** Admin | Users/invitations, roles, audit viewer, organization settings, per-organization export, backup monitoring | L8 | Role matrix and tenancy tests | 4–6 |
| **L10** Cutover | All routes on Laravel; legacy read-only for 2–4 weeks, then archived | All green + owner sign-off | Legacy routes removed after approval | 3–5 |

Total ≈ **62–99 focused developer-days** [A], excluding waiting time for approvals.

## 3. Why offline sync is ported last

The sync endpoints call the same business functions as the online screens. They can
switch only when every action they call (`pos_sale`, `table_*`, `expense_create`) is
served by Laravel. Until then, legacy `sync/push` stays the single writer for those
offline actions, and the Laravel POS/tables screens queue to that same endpoint
contract.

## 4. Per-module procedure

1. Read the legacy code and `BUSINESS_LOGIC_CATALOG.md`. Update the parity matrix row.
2. Write characterization tests on a copy DB (legacy).
3. Implement models, requests, policies, actions and views (functional port).
4. Run the parity harness (same fixture → legacy vs Laravel → compare DB deltas).
5. Owner review on staging/local → flip the routing and flag → monitor the logs and the
   reconciliation.
6. Optional visual polish in a separate change (`saas-product-design` gates).

## 5. Out of scope for this plan

Subscription billing, payment gateways, SMS/e-mail providers and multi-database
tenancy. Each needs separate approval.
