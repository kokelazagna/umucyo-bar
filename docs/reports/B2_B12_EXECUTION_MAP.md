# B2–B12 Execution Map – Laravel backend

**Date:** 2026-12-04 · **Branch:** `phase-4-b1-laravel-foundation` (HEAD `1766408`, B1 + B1.1
committed and pushed with owner approval) · **Status:** reference map, no new decisions.

**Sources (approved):**
- the phase list and per-phase tests are copied from
  `docs/reports/COMPLETE_MIGRATION_STATUS_2026-11-27.md` §9 (made binding by **D-019**);
- the architecture is from **D-020**;
- the B2 sub-steps are from `B1_FINAL_REVIEW_2026-12-04.md` §10;
- workflow rules W1–W26 are from `docs/architecture/BUSINESS_LOGIC_CATALOG.md`;
- the parity rows are from `docs/migration/FEATURE_PARITY_MATRIX.md`;
- the file layout is from `docs/architecture/LARAVEL_PROJECT_STRUCTURE.md` (P-004).

Nothing here invents a phase. Where this map adds a detail (expected file names, blockers),
it is labelled **[derived]**.

## 0. Ground rules for every phase

These rules come from CLAUDE.md, D-019, D-020 and the 2026-12-04 checkpoint.

- **Not user-facing during B2–B11.** The legacy app stays the single writer (§9 note, D-020
  "one authoritative writer per workflow"), so there are no dual writes. Laravel runs only
  on `umucyo_dev` / `umucyo_laravel_test`, and the live `bar_management_db` is refused in
  code (B1.1).
- **Schema:** additive migrations only. Each one needs owner approval **and** a verified
  backup (CLAUDE.md §6). No `migrate:fresh`, `db:wipe`, `DROP` or `TRUNCATE`.
- **Every phase ends with:**
  - focused tests;
  - the Laravel suite;
  - the legacy regression suites on an isolated `*_test` copy (reference 92/92,
    cross-tenant 36/37 with known C5, login 15/15, acceptance 31/31, render 8/8);
  - lint and the path check;
  - a check that the real DB is unchanged;
  - a phase report in `docs/reports/`;
  - an update to `PROJECT_STATUS.md`.

  **Then stop** if an owner decision is required.
- No commit, push, merge or deployment without explicit approval. No frontend (F0–F8)
  before B12 acceptance (D-019).
- Full backup/restore is SUPER_ADMIN only (D-010). Test data is classified before any
  deletion, which needs separate approval (D-011).

## 1. Conflicts between roadmap documents (resolved by recorded decisions)

| # | Conflict | Resolution |
|---|---|---|
| C-1 | `LARAVEL_MIGRATION_PLAN.md` and `FEATURE_PARITY_MATRIX.md` use stages **L0–L10** (P-013: full-stack, module by module) | **D-019 replaces P-013's order**: B0–B12 backend, then F0–F8. L-stage labels are kept only as cross-references below |
| C-2 | L0 contains the design-system shell and the Laravel → legacy login handoff (P-005) | Shell → F-phases (D-019). The login handoff is a cutover concern (routing, P-004/P-005), **not** a B-phase; B3 builds Sanctum session login on the API only |
| C-3 | §9 B2 says relationships "matching the **62** FKs" | The live schema has **76 FKs** since migration 003 (D-023, verified B1). B2 must match all 76 |
| C-4 | Catalog and project structure say **14 reports**; the B9 row says "14 report endpoints" | `tests/legacy_reference_test.php` fingerprints **15** report outputs. **Resolved 2026-12-04 (B3 check):** the registry `report_service.php:29-43` has **15** reports (the catalog/structure docs are outdated). B9 ports 15 |
| C-5 | `TARGET_ARCHITECTURE.md` specifies `database` session/cache/queue drivers; B1 uses `file`/`sync` | Proposal **P-016** (not yet recorded): `file`/`sync` until B3, then `database` drivers via additive migrations. **Owner decision needed before B3** |
| C-6 | `TESTING_STRATEGY.md` once said `umucyo_test` + `RefreshDatabase` | Corrected in B1.1: `umucyo_laravel_test`, `DatabaseTransactions`, no `RefreshDatabase` (destructive commands are prohibited). Proposal **P-015** is to record this |
| C-7 | `TENANCY_ARCHITECTURE.md` mentions `is_platform_admin`; D-010 says `SUPER_ADMIN` | D-010 governs ("replaces the earlier `is_platform_admin` wording"). The data model (flag vs. role table) is **not yet decided**: COMPLETE_MIGRATION_STATUS §13 item 7 |
| C-8 | P-005 has Laravel owning login "from L0" | Under D-019 Laravel is not user-facing until cutover. Login ownership switches only at the approved cutover (CLAUDE.md §17) |

## 2. Order and dependencies

```
B1 (done) ─► B2 Models ─► B3 Identity & tenancy ─► B4 Master data ─► B5 Inventory & purchasing
                                                                  └► B6 Money (cash, expenses, debts)
B5 + B6 ─► B7 Sales ─► B8 Tables ─► B9 Reports & dashboard ─► B10 Offline sync ─► B11 Admin & platform ─► B12 Acceptance
```

- B3 depends on B2: User, Organization and Role models.
- B4–B11 depend on B3: authentication, tenant context and Policies on every endpoint.
- B7 depends on B5 (stock ledger, WAC) and B6 (cash ledger, debts).
- B8 reuses the B7 sale and payment logic (a tab is an open sale).
- B9 reads everything.
- B10 replays B7/B8/B6 actions (W23 whitelist: `pos_sale`, `table_draft_add`,
  `table_draft_update`, `table_serve`, `table_settle`, `expense_create`).
- B11 needs B3 identity plus the D-010 SUPER_ADMIN model.

## 3. Phase cards

Legend: **DB** = database changes. "§9" = the binding test column of COMPLETE_MIGRATION_STATUS.

### B2 – Models (L-ref: part of L0/L1)

- **Scope (§9):** 31 Eloquent models, relationships matching the FKs (76, C-3), decimal
  casts, `BelongsToOrganization` + global scope + `creating` hook.
- **Sub-steps (B1 review §10):**
  - **B2.1:** `TenantContext`, `BelongsToOrganization`, an append-only concern, the
    decimal policy, and backed enums for the 26 enum columns.
  - **B2.2:** reference models (Organization, Role, Location, User mapped to legacy
    columns).
  - **B2.3:** master data.
  - **B2.4:** transactional and ledger models. `schema_migrations` gets no model.
- **Expected files:**
  - `platform/app/Models/*` (30 models + the User remap);
  - `app/Support/Tenancy/{TenantContext,OrganizationScope,BelongsToOrganization}.php`;
  - `app/Models/Concerns/AppendOnly.php`;
  - `app/Enums/*`;
  - `tests/Unit/Models/*`, `tests/Feature/Models/*`.
- **DB:** none. No migrations, no seeders, no writes outside test transactions.
- **Tests (§9 + review):**
  - every FK in `information_schema` has a matching relationship;
  - every enum value in the schema has an enum case;
  - casts round-trip (decimals as strings, quantities as int);
  - the scope and `creating` hook, with cross-tenant isolation;
  - `organization_id` mass assignment ignored;
  - ledger update/delete refused;
  - schema unchanged;
  - legacy suites green.
- **Acceptance:** all green; no schema diff on any database; report.
- **Risks/blockers:**
  - The global scope must fail closed (throw when no tenant is set) without breaking the
    console or tests.
  - The legacy timestamp columns differ per table.
  - **Blocker:** none. Started 2026-12-04 under the checkpoint instruction "Execution in
    focused batches B2–B6".

### B3 – Identity & tenancy (L-ref: L0) – decisions approved (D-025), implemented on the copies 2026-12-04 (`B3_IDENTITY_TENANCY_REPORT.md`)

- **Scope (§9):** auth (legacy hashes valid), `organization_user` membership (P-006),
  `TenantContext` middleware, Policies, SUPER_ADMIN (D-010), throttling.
- **Expected files [derived]:**
  - `Http/Controllers/Auth/*`;
  - `Http/Middleware/{EnsureActiveMembership,SetTenantContext}`;
  - `Policies/*`;
  - `Models/Membership`;
  - additive migrations.
- **DB:** additive (each needs approval + backup):
  - `organization_user`, backfilled from `users.organization_id`/`role_id`;
  - the SUPER_ADMIN storage;
  - `sessions`/`cache`/`jobs` tables if P-016 is approved.

  Copies first; the real DB only at the approved cutover.
- **Tests:**
  - login with legacy `password_hash` values;
  - session regeneration;
  - inactive user or suspended organization → 403;
  - role matrix (owner/manager/cashier/stock_manager);
  - CSRF on the first POST (B1.1 gap);
  - throttling;
  - cross-tenant;
  - organization switch only to an active membership;
  - SUPER_ADMIN is not an organization role.
- **Acceptance:** tests green; legacy login unchanged (15/15).
- **Owner decisions required before starting:**
  - the SUPER_ADMIN data model (§13 item 7, C-7);
  - approval of the B3 migrations and a backup;
  - P-016 (drivers);
  - recording P-014/P-015.

### B4 – Master data API (L-ref: L1) – implemented on the copies 2026-12-04, committed `eaee0ca` (`B4_MASTER_DATA_REPORT.md`)

- **Result:** 23 new endpoints; parity vs the real legacy controllers 46/46 steps + 7/7 tables.
  No DB change. Not ported: the customer statement (→ B6, legacy defect, owner decision) and
  the "Other / New…" inline creation (→ B5/B7).

- **Scope (§9):** categories, units and price history, products, suppliers, customers
  (Form Requests, Policies, `/api/v1/...`).
- **Workflows:** W2 (product + units, unique code/barcode, prices ≥ 0), W3 (unit
  conversion / price change, `product_price_history`, reason, audit).
- **Expected files:**
  - `Http/Controllers/{Categories,Products,Suppliers,Customers}`;
  - `Http/Requests/*` (mirroring `app/validators/*`);
  - `Actions/Inventory/{CreateProduct,UpdateProduct,UpdateUnitConversion}`;
  - `Actions/Customers/CreateCustomer`;
  - `Services/AuditLogger`.
- **DB:** none expected.
- **Tests:**
  - feature tests;
  - tenancy tests;
  - parity vs legacy (same rows for the same input; global uniques still enforced until
    migration 004).
- **Acceptance:** parity rows Categories, Suppliers, Products & units, Unit conversion &
  price history, Customers.
- **Risks:**
  - The global unique keys (`product_code`, `barcode`) stay until migration 004.
  - Code generators must stay compatible.

### B5 – Inventory & purchasing (L-ref: L2)

- **Scope (§9):** stock adjustments/movements, purchases (draft/confirm/cancel/pay), WAC.
- **Workflows:**
  - W4: lock, never < 0, movement with balance.
  - W5: lines in base units.
  - W6: WAC `((oldQty·oldAvg)+(addQty·cost))/newQty`, or `cost` when newQty ≤ 0.
  - W7: cancel guard "stock < purchased qty".
  - W8: paid + amount ≤ total; cash needs an open session.
- **Expected files:**
  - `Actions/Inventory/AdjustStock`;
  - `Actions/Purchasing/{CreatePurchase,ConfirmPurchase,CancelPurchase,PayPurchase}`;
  - `Services/{StockLedger,CostingService,Money}`.
- **DB:** none expected.
- **Tests (§9):** parity for stock, WAC (4-decimal), the cancel guard and payment limits;
  lock order equal to the legacy code.
- **Risk:** W8 cash payments need the B6 `CashLedger`. **[derived]** Build the
  `CashLedger` service first in B5, or do W8 at the start of B6.
- **Done 2026-12-04, accepted by the owner, committed `f41394c`:** 8 routes, save/confirm/cancel + adjustments, `Money`/`CostingService`/`StockLedger`; parity 48/48 steps, 7/7 tables, supplier history; 6,000 PHP 8.2 cost vectors equal. **W8 (`PayPurchase`, amount paid at creation) moved to the start of B6** (owner boundary). Report: `docs/reports/B5_INVENTORY_PURCHASING_REPORT.md`.

### B6 – Money (L-ref: L3 + L4)

- **Scope (§9):** cash sessions/reconciliation, expenses, debts & payments.
- **Starts with (from B5):** `CashLedger`, then W8 `PayPurchase` and the purchase "amount paid now" field (B5 report §5). Owner decision first: the customer statement (B4 report §5).
- **Workflows:**
  - W18: one open session (**per organization**, a known legacy defect to fix, not copy).
  - W19: movement types.
  - W20: expected = opening + Σin − Σout; variance > 0.009 needs a note.
  - W21: oldest debts first, open → partial → paid.
  - W22: a cash expense → `expense/out`.
- **Expected files:**
  - `Actions/Cash/*`;
  - `Actions/Customers/PayCustomerDebt`;
  - `Actions/Expenses/CreateExpense`;
  - `Services/CashLedger`.
- **DB:** none expected.
- **Tests (§9):** parity for expected/variance and allocation order; duplicates; cross-tenant.
- **Risk:** the W18 global-vs-organization difference is a deliberate fix. Document it in
  the parity evidence. *(2026-12-04: legacy is already organization-scoped since S1, only without a lock; see the proposal §2.)*
- **Built 2026-12-04 (D-026), accepted, committed `cb5918b` (legacy fixes `a097e81`), not pushed:** 15 endpoints, `CashLedger`, W8 supplier payments, statement Option A; parity 60/60 steps, 9/9 tables. Report: `docs/reports/B6_MONEY_REPORT.md`.

### B7 – Sales (L-ref: L5)

> **Status:** built and tested (D-028, P-027…P-031), accepted (D-029), committed `cbc0132`
> (+ `c892fe0`, `7aec28f`) and pushed 2026-12-04 (D-030); see
> `B7_SALES_REPORT.md`. Idempotency without a new table (`sync_log.client_id`).

- **Scope (§9):** POS checkout (idempotency), receipts, cancellation, split payments, credit.
- **Workflows:**
  - W9: discount ≥ 0; per-line lock; "Not enough stock"; frozen `unit_cost = avg_cost`.
  - W10: duplicate guard → 409.
  - W11: cancel (manager, reason, restore stock at the frozen cost, refund, reverse the
    debt).
- **Expected files:**
  - `Actions/Sales/{CreateSale,CancelSale}`;
  - `Services/ReceiptNumberGenerator`.
- **DB:** none expected (an idempotency-key store may need an additive table: **[derived]**
  decide in B7, approval-gated).
- **Tests (§9):** parity for stock, frozen cost, credit limit and duplicates.
- **Risk:** the global unique `sales.receipt_no` until migration 004.

### B8 – Tables (L-ref: L6)

> **Built 2026-12-07 (D-031, P-032…P-036), accepted (D-032), committed `2791393` (+ `d3393b6`)
> and pushed (D-033):** see `B8_TABLES_REPORT.md`.
> 19 endpoints; no schema change; settle idempotency through `sync_log.client_id`.

- **Scope (§9):** areas/tables, sessions, rounds, serve, void, settle, transfer, merge.
- **Workflows:**
  - W12: one open session per table.
  - W13: drafts never touch stock.
  - W14: serve deducts exactly once.
  - W15: void (manager, compensating).
  - W16: settle.
  - W17: transfer/merge.
- **Expected files:** `Actions/Tables/*` (9 actions per LARAVEL_PROJECT_STRUCTURE §2).
- **DB:** none expected.
- **Tests (§9):** port of the acceptance scenarios (31 checks).
- **Risk:** test residue (≈154 areas / 162 tables) in the data. Classify before any
  deletion (D-011); never delete in B8.

### B9 – Reports & dashboard (L-ref: L7)

- **Scope (§9):** report endpoints + exports, dashboard metrics (W26).
- **Expected files:**
  - `Reports/*` + `ReportRegistry`;
  - `Reports/Exporters/{Xlsx,Csv}`;
  - `Http/Controllers/{Reports,Dashboard}`.
- **DB:** none expected.
- **Tests (§9):** each report equals the legacy output on the same data
  (`legacy_report_fingerprint.json`); tenant-scoped.
- **Note:** 15 reports (C-4 resolved).

### B10 – Offline sync API (L-ref: L8)

- **Scope (§9):** `sync/data`, `sync/push` with the same contract and `sync_log`.
- **Workflows:**
  - W23: `client_id` is inserted before the action runs, so a repeat is a duplicate.
  - W24: the snapshot.
- **Expected files:**
  - `Actions/Sync/{ProcessSyncBatch,ProcessSyncItem}`;
  - `routes/sync.php` or `/api/v1/sync/*`.
- **DB:** none expected.
- **Tests (§9):** duplicate = no-op; legacy queued items accepted; server re-validation
  (session, CSRF, role, organization, stock, prices, cash session).
- **Risk:** the contract must stay byte-compatible with `public/assets/js/offline.js`.

### B11 – Admin & platform (L-ref: L9)

- **Scope (§9):** users/invitations, audit viewer, organization settings, per-organization
  export, SUPER_ADMIN backup/restore operations.
- **Test target:** role/tenancy tests; **C5 closed** (the cross-tenant test reaches 37/37).
- **Expected files:**
  - `Http/Controllers/{Users,Audit,Settings,Organizations}`;
  - `Actions/Organizations/*`;
  - `Jobs/{GenerateExport,VerifyBackup}`.
- **DB:** possibly an additive invitations table. **[derived]** Approval-gated.
- **Risk:** full backup/restore restricted to SUPER_ADMIN (D-010); never in the
  organization UI.

### B12 – Backend acceptance

- **Scope (§9):** API documentation (OpenAPI), security review, full parity run.
- **Acceptance:** **owner approval of the backend.** Only then F0–F8 (D-019), and then
  per-module cutover (P-004/P-005) with separate approvals.

## 4. Progress

Tracked in `PROJECT_STATUS.md` → "B-phase checklist". Only verified results are marked done.
