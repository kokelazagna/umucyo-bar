# B13 – Backend gap closure: report

**Date:** 2026-12-07 · **Branch:** `phase-4-b1-laravel-foundation` · **Approval:** D-056
("Approve B13") of `docs/reports/B13_GAP_CLOSURE_PROPOSAL.md` · **Status:** built and tested on the
copies, **accepted by the owner 2026-12-07 (D-058)**. Nothing committed or pushed.

Labels: **[V]** verified in this session, **[R]** read from the cited document.

## 1. Summary

The nine gaps G1–G9 of `F0_F8_FRONTEND_ASSESSMENT.md` §6 are closed as approved. G7 needed no
backend change (owner: keep the accepted / duplicate / rejected sync model). The API grows from
100 to **118 operations** (18 new). The legacy app was not changed. The real database was not
touched [V].

## 2. What was built

| Gap | Endpoints (prefix `/api/v1`) | Notes |
|---|---|---|
| **G1** password recovery | `POST auth/forgot-password`, `POST auth/reset-password` | Same answer for every address (no account enumeration). A link only for an **active** user with that e-mail. 64-character token, stored only as SHA-256, compared in constant time; valid 60 minutes, works once, a new request replaces the old token. The new bcrypt hash ends every session of the user (Sanctum `AuthenticateSession` compares the session's password hash on each request). Rate limit `password-reset`: 5/min per IP and e-mail. Audit `password_reset_requested`, `password_reset_self`. Mail through the configured mailer (`log` in development). Accounts without an e-mail keep the owner reset (B11) |
| **G2** profile and password | `GET/PUT auth/profile`, `PUT auth/password` | Full name, e-mail (globally unique, B11 messages) and phone. Username and role stay owner-managed (sent values are ignored). Password change needs the current password (throttled 5 failures/min); the other sessions end, this one continues. Audit `profile_update`, `password_change` |
| **G3** platform administrators | `GET/POST platform/admins`, `POST platform/admins/{id}/disable`, `…/enable` | Same rules as `umucyo:platform-admin:create` (P-017; the command stays for the first account). Not yourself; the last active administrator is never disabled (active rows locked first; defence in depth, since the acting admin is itself active). Platform audit events `platform_admin_created/disabled/enabled` |
| **G4** dashboard periods | `GET dashboard?period=today\|yesterday\|this_week\|this_month` | Adds `period` {key, from, to} and `figures` (the same formulas as `today`, over the period's dates; week starts Monday; dates from the database `CURDATE()`). `today` is unchanged (the B9 parity test still passes). Unknown period: 422. `figures` follows the money role, like `today` |
| **G5** card payments | – (new value) | `card` accepted wherever `bank` is: POS checkout, tab settlement, debt payments, expenses, supplier payments. Never drawer cash (every cash rule checks `=== 'cash'`), so no `cash_transactions` row. Daily sales shows "Collected by card". Offline sync still rejects it (online only, like bank) |
| **G6** plans | `GET/POST platform/plans`, `PUT platform/plans/{id}`, `GET/PUT platform/organizations/{id}/subscription`, `GET organization/subscription` | Plan records (code, name, user limit, outlet limit, active/retired); one subscription per organization (plan, status, trial end, period end, note), written only by SUPER_ADMIN. The owner reads it (without the platform note). **Enforced:** adding or re-activating a member beyond the plan's user limit gives 422 (subscription row locked). No prices, no billing |
| **G7** sync conflicts | – | No backend change (owner decision) |
| **G8** theme | `GET/PUT auth/preferences` | `theme`: system (default), light or dark, per user |
| **G9** POS catalogue | `GET pos/products?q=&category=&page=&per_page=` | `pos.sell`. Active products with at least one unit, searchable (name, code, brand, exact barcode; LIKE wildcards escaped), paginated, units with selling prices, stock and the low-stock flag. **No costs.** The offline snapshot keeps its legacy 1,000-product limit |

**Deliberate difference from the proposal (G6):** the user limit is also enforced when a member is
re-activated (user toggle, or an update that sets the status back to active). Otherwise the limit
could be passed by creating inactive users and activating them later. Inactive users take no seat.

## 3. Schema (copies only)

Four additive Laravel migrations, applied with `migrate` only on `umucyo_dev` and
`umucyo_laravel_test` [V]. Each `down()` refuses, so nothing can be rolled back by accident.

| Migration | Change |
|---|---|
| `2026_12_07_000001_add_card_payment_method` | `card` added to `payments.method`, `debt_payments.method`, `expenses.payment_method` |
| `2026_12_07_000002_create_password_reset_tokens_table` | `password_reset_tokens` (e-mail PK, token hash, created_at) |
| `2026_12_07_000003_create_user_preferences_table` | `user_preferences` (user_id PK + FK, theme) |
| `2026_12_07_000004_create_plans_and_subscriptions_tables` | `plans`; `organization_subscriptions` (unique per organization, FKs to organizations, plans and platform_admins) |

**Backups before the migrations:** `mysqldump` of both copies into the session's scratch folder
(not the repository), verified by restoring into throwaway `*_test` databases. The restores had 34
tables each and identical CHECKSUMs [V]. The two throwaway databases
(`umucyo_dev_b13check_test`, `umucyo_laravel_test_b13check_test`) still exist; deleting them needs
your approval.

**Real database:** read-only check after the work: still 31 tables, `payments.method` still
`enum('cash','mobile_money','bank')`, none of the new tables [V]. Laravel still refuses it.

## 4. Files

- **New:**
  - controllers `Auth/PasswordResetController`, `Auth/AccountController`, `Platform/PlatformAdminController`, `Platform/PlanController`, `Pos/PosCatalogController`;
  - models `Plan`, `OrganizationSubscription`, `UserPreference`; enums `PlanStatus`, `SubscriptionStatus`, `Theme`;
  - `Support/Admin/PlanLimit`, `Notifications/PasswordResetLink`;
  - the four migrations;
  - tests `tests/Feature/Gaps/{CardCatalogDashboardTest, AccountSelfServiceTest, PlatformAdminsPlansTest}`.
- **Changed:**
  - `routes/api.php`, `AppServiceProvider` (limiter);
  - `DashboardController`, `DashboardData`, `DailySales`, `PaymentMethod`;
  - the method lists in `CreateSale`, `SettleTab`, `PayCustomerDebt`, `PurchaseInput`, `ProcessSyncItem`;
  - `SaveUser`, `ToggleUser`, `Admin/OrganizationController`, the `CreatePlatformAdmin` docblock;
  - `database/schema/mariadb-schema.sql` regenerated with `schema:dump` (no `--prune`) from `umucyo_dev`, as after B3: four `CREATE TABLE`s, the four migration rows and `card` in the three enums; 0 `DROP`;
  - schema inventory tests `FoundationTest` and `SchemaMappingTest`: the four new tables, 9 Laravel-owned FKs, 85 FKs in all, 31 enum columns; `password_reset_tokens` has no model on purpose (token hashes, read only by the reset controller); `OrganizationSubscription` is not tenant-scoped on purpose (written by SUPER_ADMIN, tenant reads filter on the session organization);
  - tests: route inventory 118 and new public and own-account routes (`BackendSecurityTest`), coverage 118 (`OpenApiCoverageTest`), daily-sales row (`ReportsApiTest`, `ReportsDashboardParityTest`), invalid-method examples `card` → `cheque` (`MoneyApiTest`).
- **Parity data:** the parity scenarios used `card` as the *invalid* method example; they now use `cheque`.
  - The legacy fingerprints were regenerated on PHP 8.2.
  - Only `scenario_sha1` / `fixture_sha1` changed. The legacy outputs are identical.
- **Docs:**
  - `docs/api/openapi.json`, 118 operations, version `1.0.0-b13`;
  - `BACKEND_OPEN_ITEMS.md`: O20 done, new O21–O24;
  - `DECISIONS.md` D-057; `PROJECT_STATUS.md`.

## 5. Tests

All real results from 2026-12-07 [V].

| Suite | Result |
|---|---|
| **Laravel full suite** (PHP 8.4, `umucyo_laravel_test`) | **235 passed, 7 skipped, 0 failed** (26,982 assertions). The 7 skips are the usual on-demand ones: 4 concurrency (`RUN_CONCURRENCY=1`), 2 benchmarks (`RUN_BENCHMARK=1`), 1 guard probe that depends on the copy. B12 was 219 passed / 1 skipped in the run without those opt-in variables, so the B12 count is not directly comparable |
| New B13 tests (`tests/Feature/Gaps`, 22 tests) | 22 passed: card (no cash row, daily sales, offline rejection), POS catalogue (no costs, search, category, paging, roles, cross-tenant), dashboard periods (the month equals the sum of its days; `today` unchanged; 422; money role), reset (same answer for unknown, inactive and known e-mails; hash only; single use; expiry after 60 minutes; newer link replaces older; other sessions end; rate limit), profile, password (current password, throttle, this session kept), theme per user, guests 401, platform admins (create, disable, enable, not yourself, audit), plans (no price, retire, code fixed), subscriptions (active plan only, owner-only read without the note, another organization sees none), user limit (create and re-activation; no limit without `max_users`) |
| First full run | 6 failures, all in the schema inventory tests (`FoundationTest`, `SchemaMappingTest`), which pin the exact tables, FKs and enum casts. Fixed by mapping the new tables (enums, `UserPreference` model, relationships), regenerating the schema dump and updating the inventories. That run also found and fixed one bug: an enum written as text in the subscription audit detail |
| Security inventory (`BackendSecurityTest`, `OpenApiCoverageTest`) | Pass: 118 routes; every write route needs CSRF (419 without it); every tenant route has an ability or a recorded reason; the OpenAPI file matches the routes in both directions |
| Pint | Pass |
| Legacy suites (PHP 8.2, `umucyo_live1011_test`, regression only, legacy code unchanged) | cross-tenant 42/42, reference 92/92, login 15/15, acceptance 31/31, render clean, path check pass, lint: only the known `tests/_test_head3.php` (O12). `legacy_report_fingerprint.json` saved before and restored after (byte-identical) |
| Real database | Read-only check after the work: 31 tables, no new tables, `payments.method` without `card` |

**Not run:** the opt-in concurrency and benchmark tests (no B13 change touches those paths), and a browser test (no frontend yet).

## 6. Open points and risks

- **O21:** the real database gets the B13 schema only at the cutover, with a backup and a separate approval. Until then the legacy app does not know `card`.
- **O22:** a real e-mail needs SMTP settings at deployment. The `/reset-password` page that the link opens is built in F1.
- **O23:** the outlet limit is stored, not enforced.
- **O24:** the subscription status is informational.
- Password reset while signed in: posting a reset from a browser that still holds a session of the same user ends that session too (by design: every session ends).

## 7. Acceptance requested

Please accept B13 as built. After acceptance:
- the commit, when you ask for it;
- then F0 (already approved, D-054).
