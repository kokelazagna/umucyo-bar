# B13 – Backend gap closure: proposal

**Date:** 2026-12-07 · **Branch:** `phase-4-b1-laravel-foundation` · **Status:** proposal,
**waiting for owner approval** (it includes schema changes, which need explicit approval).

**Owner instruction (2026-12-07):** "Work on the new Laravel project because the legacy migration
has been finished; leave the legacy aside if no problem will cause; fix the gaps you mentioned."
**Owner answers:** card like bank; plan records without billing; email reset link; keep the sync
model. The gaps are G1–G9 of `docs/reports/F0_F8_FRONTEND_ASSESSMENT.md` §6.

## 1. What changes for the legacy app

- From now on, **no legacy code change and no legacy parity work** for new features. The legacy
  app stays untouched and keeps running as the production app until the cutover (F8).
- **No problem for the legacy app:** every schema change below is additive and is applied **only
  to the copies** (`umucyo_dev`, `umucyo_laravel_test`). The real database is not touched; Laravel
  still refuses it.
- **One point to remember for the cutover (not now):** when the real database gets the `card`
  value, any legacy screen still in use would not list card amounts by method. That is checked in
  the F8 cutover plan, module by module.

## 2. Gap fixes

| Gap | Fix | Schema (copies only) |
|---|---|---|
| **G1** password recovery | `POST /auth/forgot-password` (always the same answer, throttled, no account enumeration) sends a 60-minute reset link by e-mail; `POST /auth/reset-password` (token, e-mail, new password, confirmation) sets a new bcrypt hash, ends the user's other sessions and writes the audit row `password_reset_self`. Accounts without an e-mail keep the owner reset. Development uses the `log` mailer; real sending needs SMTP settings at deployment | New table `password_reset_tokens` (e-mail, hashed token, created_at) |
| **G2** self-service profile | `GET /auth/profile`; `PUT /auth/profile` (full name, phone, e-mail; global uniqueness as B11); `PUT /auth/password` (current password, new, confirmation). Audited | – |
| **G3** platform administrators | `GET/POST /platform/admins`, `POST /platform/admins/{id}/disable`, `…/enable`. Not yourself, and never the last active administrator (locked check, as K3). Audited as platform events | – (table exists) |
| **G4** dashboard periods | `GET /dashboard?period=today\|yesterday\|this_week\|this_month`. Default `today` gives exactly today's figures, as now. The same formulas run over the period's date range (Africa/Kigali) | – |
| **G5** card payments | New method `card` wherever `bank` is accepted: POS checkout, tab settlement, debt payments, expenses and supplier payments. Card is **never drawer cash**: no `cash_transactions` row, as bank. The daily-sales report shows "Collected by card". The offline sync contract is unchanged (offline still allows cash and mobile money only) | `ALTER … MODIFY` the enums `payments.method`, `debt_payments.method`, `expenses.payment_method` to add `card` (additive) |
| **G6** plans | Platform-wide plans (code, name, user limit, outlet limit), and one subscription row per organization (plan, status `trial`, `active`, `past_due` or `cancelled`, trial end, period end, note). Platform endpoints: plans list, create and update; set an organization's plan and status. Tenant: `GET /organization/subscription` (owner, read only). **Enforced:** creating a member beyond the plan's user limit gives 422. The outlet limit is stored for later (no outlet API yet). The status is informational: access is still blocked only by suspension. No prices, no billing, no payment provider | New tables `plans` and `organization_subscriptions` |
| **G7** sync conflicts | No backend change (owner: keep the model). The frontend shows rejected items with Retry and Discard (F7) | – |
| **G8** theme per user | `GET/PUT /auth/preferences` (`theme`: system, light or dark) | New table `user_preferences` (user_id, theme) |
| **G9** POS catalogue | `GET /pos/products?q=&category=&page=` for `pos.sell`: active products with units and selling prices, paginated and searchable, no costs. Removes the 1,000-product limit for the online POS; the offline snapshot keeps it | – |

## 3. Safety

- **Backups:** before the migrations, `mysqldump` of `umucyo_dev` and `umucyo_laravel_test`
  into the session's scratch folder (not the repository), verified by restoring into a throwaway
  `*_test` copy.
- **Migrations:** new, additive Laravel migrations run with `migrate` (never fresh, refresh or
  reset) only on the two copies. The database guard keeps refusing `bar_management_db`.
- **Tenancy:** organization only from the session; plans and platform administrators sit behind
  the platform guard; cross-tenant tests for every new tenant endpoint.
- **Money:** card follows the bank rules exactly; no change to totals, costs or cash
  reconciliation, except that card amounts are now listed under their own method.

## 4. Tests

Feature tests for each gap (success, validation, roles, guest, CSRF, cross-tenant, audit),
including:
- the reset token expires and works once;
- forgot-password answers the same for an unknown e-mail;
- the last platform administrator is kept;
- a dashboard period gives the same figures as summing the days;
- card creates no cash transaction and appears in the daily-sales report;
- the user limit is enforced;
- the POS catalogue hides costs and other organizations' products.

`docs/api/openapi.json`, the coverage test and the route inventory are updated.

The full Laravel suite runs, and so do the legacy suites, as a regression check only; the
legacy code is not changed.

## 5. Order

B13 first (the gaps you asked for, and F1–F2 need them), then F0, which is already approved
(D-054, packages installed).

## 6. Approval requested

One approval covers: the new tables `password_reset_tokens`, `plans`, `organization_subscriptions`
and `user_preferences`; adding `card` to the three payment enums on the copies; the endpoints of
§2; and the backups of §3.
