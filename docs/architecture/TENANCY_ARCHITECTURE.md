# Tenancy Architecture

**Status: Proposal (2026-11-27); B3 implemented on the copies 2026-12-04** (membership, tenant middleware, role matrix, dedicated SUPER_ADMIN guard; see `docs/reports/B3_IDENTITY_TENANCY_REPORT.md`, P-017 supersedes `is_platform_admin`). Labels: [V] verified · [R] recommendation · [A] assumption.

## 1. Model

- **Single database, shared schema, row-level tenancy** by `organization_id` [V current
  design]. This is the cheapest and simplest approach for one server.
- `organizations` (2 rows: Default, `te2`) and `locations` (2 rows) exist [V].
- Today a user belongs to exactly one organization via `users.organization_id` [V].

### Proposed membership (P-006) [R]

An additive table `organization_user` (id, organization_id, user_id, role_id, status,
invited_by, joined_at, unique(organization_id, user_id)), with a backfill from
`users.organization_id`/`role_id`. `users.organization_id` stays as the *default
organization* during the transition. This enables the organization switcher,
invitations and per-organization roles.

## 2. Tenant context (defense in depth) [R]

| Layer | Mechanism |
|---|---|
| 1. Middleware | `EnsureActiveMembership`: the user is active, the membership is active, the organization is `active` (otherwise logout or 403 with a friendly page). `SetTenantContext`: `TenantContext::set($membership->organization)` from the **session's** selected membership id, never from request input |
| 2. Model | The `BelongsToOrganization` trait adds `OrganizationScope` (a `where organization_id = ?` global scope) and a `creating` hook that sets `organization_id` from `TenantContext` and **throws** when no context is set |
| 3. Policies | `view/update/delete/cancel/pay`: `$model->organization_id === TenantContext::id()` plus role ability |
| 4. Actions | Sensitive workflows re-check ownership on locked rows: `Product::whereKey($id)->lockForUpdate()->firstOrFail()` (scoped) and assert that related ids (customer, table, cash session, unit) belong to the same organization |
| 5. Database | `organization_id NOT NULL` + FK on every aggregate (after migration 003), organization-scoped unique keys, composite indexes `(organization_id, …)` for hot queries |
| 6. Tests | `tests/Tenancy`: for every model and endpoint, organization A cannot see or affect organization B |

`withoutGlobalScopes()` is allowed only in reviewed platform-admin code and in
migrations, and each use is listed in this document.

## 3. Tenant-owned vs. child tables [V schema]

- **Aggregates with `organization_id`** (22): users, locations, categories, products,
  suppliers, purchases, customers, customer_debts, debt_payments, cash_sessions,
  cash_transactions, sales, expenses, expense_categories, stock_adjustments,
  stock_movements, bar_areas, table_sessions, orders, order_items, sync_log, audit_logs.
- **Child tables reached via their parent:** product_units, product_price_history
  (product); purchase_items (purchase); sale_items, payments (sale); bar_tables
  (bar_area).
- **Global:** organizations, roles, schema_migrations.
- Decision pending: whether child tables also get a denormalized `organization_id`
  for simpler safety checks [R: yes for `bar_tables`, `payments` and `sale_items`, which
  are hot in reports].

## 4. Coverage by surface [R]

| Surface | Rule |
|---|---|
| Reads | Global scope; reports built with scoped query builders (`Reports/*`) |
| Inserts | The `creating` hook; child rows inherit the parent's `organization_id` |
| Updates/deletes | Policy + scoped lookup; financial records are never deleted (cancel/reverse) |
| Reports, exports, dashboard | Scoped builders only; the export file name includes the organization slug |
| Jobs | The job payload carries `organization_id`; the job calls `TenantContext::set()` first |
| Scheduler/cron | Iterates organizations explicitly |
| Offline sync | `sync/data` is scoped; `sync/push` resolves the tenant from the session, validates every referenced id within it, `sync_log.organization_id` is set, `client_id` stays globally unique |
| Backup/restore | Full DB is operator-only; per-organization export is scoped (P-007) |
| Audit log | Every entry carries `organization_id`, including login events |

## 5. Identity uniqueness (P-009)

Today `users.username` and `users.email` are globally unique [V].
**Recommendation [R]:** keep the login identity global (one login across organizations,
via memberships) and make business keys organization-scoped (product code, barcode,
receipt number, supplier/customer code, category, area and table names).
