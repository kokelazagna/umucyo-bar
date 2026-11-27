# Feature Parity Matrix

**Status: Planning baseline (2026-11-27).** Every row starts at `legacy`. Status flow:
`legacy` → `planned` → `in progress` → `parity verified` → `switched (fallback kept)` →
`legacy removed`. **Writer** = the single authoritative writer today.
Rules and line references: `docs/architecture/BUSINESS_LOGIC_CATALOG.md` (W#).

| Feature | Legacy implementation [V] | Laravel implementation [R] | Tables | Rules (W#) | New security controls | Required tests | Cutover requirement | Rollback | Stage | Writer | Status |
|---|---|---|---|---|---|---|---|---|---|---|---|
| Login / session | `auth_controller`, `auth.php:80,107` | Laravel auth + `EnsureActiveMembership` + handoff | users, roles, audit_logs | W1 | Throttle, org check at login, secure cookie | Auth feature, throttle, suspended org | Handoff bridge approved (P-005) | Route login back to legacy | L0 | legacy | legacy |
| Organizations & membership | `tenant_context.php` | TenantContext, `organization_user`, switcher | organizations, locations, users | – | Membership-based context | Tenancy suite | P-006 approved | Disable switcher | L0 | legacy | legacy |
| Categories | `category_controller/model` | `Categories\*`, `Category` | categories | – | Policy, scoped unique | CRUD + tenancy | Parity | Flip route | L1 | legacy | legacy |
| Suppliers | `supplier_*` | `Suppliers\*` | suppliers, purchases | – | Policy | CRUD, history, tenancy | Parity | Flip route | L1 | legacy | legacy |
| Products & units | `product_service.php:13,45` | `CreateProduct`, `UpdateProduct` | products, product_units | W2 | Policy, scoped code/barcode | Units, validation, tenancy | Parity | Flip route | L1 | legacy | legacy |
| Unit conversion & price history | `settings_service.php:16` | `UpdateUnitConversion` | product_units, product_price_history | W3 | Manager gate | Price history parity | Parity | Flip route | L1 | legacy | legacy |
| Purchases | `purchase_service.php:38,78,112,154` | `Purchasing\*` | purchases, purchase_items, products, stock_movements, cash_* | W5–W8 | Policy, locks scoped | Weighted avg, cancel guard, payment limits | Parity on fixtures | Flip route | L2 | legacy | legacy |
| Stock adjustments & movements | `stock_service.php:14`, `stock_model` | `AdjustStock`, `StockLedger` | stock_adjustments, stock_movements, products | W4 | Policy | Never negative, balance | Parity | Flip route | L2 | legacy | legacy |
| Customers & statements | `customer_*` | `Customers\*` | customers, sales, customer_debts | – | Policy | Statement totals | Parity | Flip route | L3 | legacy | legacy |
| Debt payments | `debt_service.php:14` | `PayCustomerDebt` | customer_debts, debt_payments, cash_* | W21 | Locks scoped | Oldest-first allocation | Parity | Flip route | L3 | legacy | legacy |
| Expenses | `expense_service.php:35` | `CreateExpense` | expenses, expense_categories, cash_* | W22 | Manager gate | Cash impact | Parity; offline still legacy | Flip route | L3 | legacy | legacy |
| Cash sessions | `cash_service.php:47-189` | `Cash\*`, `CashLedger` | cash_sessions, cash_transactions | W18–W20 | Per-organization open session | Expected/variance/note rule | Parity | Flip route | L4 | legacy | legacy |
| POS checkout & receipt | `sale_service.php:22`, `pos_controller.php:68-90` | `CreateSale`, POS UI | sales, sale_items, payments, products, stock_movements, cash_*, customer_debts | W9, W10 | Policy, idempotency token | Stock, cost freeze, split, credit limit, duplicate | Parity + UAT on tablet | Flip route | L5 | legacy | legacy |
| Sales history & cancel | `sale_service.php:214` | `CancelSale` | as above + table_sessions | W11 | Manager gate | Full reversal | Parity | Flip route | L5 | legacy | legacy |
| Tables, rounds, tabs | `table_service.php:30-624` | `Tables\*` | bar_areas, bar_tables, table_sessions, orders, order_items, sales | W12–W17 | Locks scoped | One open session, exactly-once serve, void, settle, transfer, merge | Parity + UAT | Flip route | L6 | legacy | legacy |
| Reports (14) & exports | `report_service.php`, `report_model.php`, `xlsx_helper.php` | `Reports\*`, exporters | all | §3 of the catalog | Scoped builders | Each report = legacy output | Parity per report | Flip route | L7 | n/a (read) | legacy |
| Dashboard | `dashboard_*` | `DashboardController` | sales, products, cash, debts | W26 | Scoped, role-based | Metric parity | Parity | Flip route | L7 | n/a | legacy |
| Offline sync & PWA | `sync_service.php`, `public/sw.js`, `offline.js` | `Sync\*`, `routes/sync.php`, `resources/js/offline` | sync_log + action tables | W23, W24 | Scoped snapshot, ids validated in tenant | Playwright offline suite, duplicates, old-queue compatibility | All online writers already switched | Route `sync/*` back | L8 | legacy | legacy |
| Users & roles | `user_*` | `Users\*`, invitations | users, organization_user, roles | – | Owner gate, per-membership role | Role matrix | Parity | Flip route | L9 | legacy | legacy |
| Audit log | `audit_*` | `AuditLogger`, viewer | audit_logs | – | Org on every row | Coverage tests | – | Flip route | L9 | legacy | legacy |
| Settings | `settings_*` | Organization settings | organizations (+settings) | – | Manager/owner gate | – | – | Flip route | L9 | legacy | legacy |
| Backup & restore | `backup_service.php:32,124` | Operator CLI + per-organization export (P-007) | all | W25 | No web restore | Export scope | P-007 decided | Re-enable legacy | L9 | legacy | legacy |
