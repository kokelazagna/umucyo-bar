# Laravel Project Structure – proposal

**Status: Proposal (2026-11-27) – awaiting approval (P-004).** Labels: [V] [R] [A].

## 1. Placement [R]

```
umucyo-bar/                 (repository root – legacy app stays here as fallback)
├── route.php, app/, public/, database/, scripts/, tests/   (legacy, unchanged)
├── platform/               (NEW Laravel 13 application)
└── docs/, CLAUDE.md, PROJECT_STATUS.md, DECISIONS.md
```

## 2. `platform/` tree [R]

```
platform/
├── app/
│   ├── Actions/                       one class per business workflow (invokable, transactional)
│   │   ├── Inventory/   CreateProduct, UpdateProduct, AdjustStock, UpdateUnitConversion
│   │   ├── Purchasing/  CreatePurchase, ConfirmPurchase, CancelPurchase, PayPurchase
│   │   ├── Sales/       CreateSale, CancelSale
│   │   ├── Tables/      OpenTableSession, AddDraftItem, UpdateDraftItem, ServeRound,
│   │   │                VoidServedItem, SettleTableSession, TransferTable, MergeTables, CloseEmptySession
│   │   ├── Cash/        OpenCashSession, CloseCashSession, DepositCash, WithdrawCash
│   │   ├── Customers/   CreateCustomer, PayCustomerDebt
│   │   ├── Expenses/    CreateExpense
│   │   ├── Sync/        ProcessSyncBatch, ProcessSyncItem
│   │   └── Organizations/ OnboardOrganization, InviteUser, SwitchOrganization
│   ├── Services/                      shared domain services (no HTTP)
│   │   StockLedger, CostingService, CashLedger, AuditLogger, Money, ReceiptNumberGenerator
│   ├── Support/Tenancy/               TenantContext, OrganizationScope, BelongsToOrganization
│   ├── Reports/                       one class per report (14 today) + ReportRegistry, Exporters/{Xlsx,Csv}
│   ├── Http/
│   │   ├── Controllers/<Module>/      Dashboard, Pos, Sales, Tables, Products, Categories, Suppliers,
│   │   │                              Purchases, Stock, Customers, Debts, Expenses, Cash, Reports,
│   │   │                              Settings, Users, Audit, Organizations, Sync, Health
│   │   ├── Requests/<Module>/         FormRequests (mirror app/validators/*)
│   │   └── Middleware/                EnsureActiveMembership, SetTenantContext, SecurityHeaders
│   ├── Models/                        Organization, Location, Membership, User, Role, Category, Product,
│   │                                  ProductUnit, ProductPriceHistory, Supplier, Purchase, PurchaseItem,
│   │                                  StockMovement, StockAdjustment, Customer, CustomerDebt, DebtPayment,
│   │                                  Sale, SaleItem, Payment, CashSession, CashTransaction, Expense,
│   │                                  ExpenseCategory, BarArea, BarTable, TableSession, Order, OrderItem,
│   │                                  SyncLog, AuditLog
│   ├── Policies/                      one per tenant model + OrganizationPolicy
│   ├── Events/ Listeners/             only where justified (SaleCompleted, StockLow)
│   ├── Jobs/                          GenerateExport, VerifyBackup
│   ├── Exceptions/                    BusinessRuleException (user-facing), TenantViolation
│   └── View/Components/               class components that need logic (DataTable, Money)
├── bootstrap/ config/ public/ (index.php, build/, sw.js, manifest.webmanifest, fonts/)
├── database/
│   ├── schema/mysql-schema.sql        baseline from `schema:dump` of the corrected DB
│   ├── migrations/                    additive only, after the baseline
│   ├── factories/                     test-only data
│   └── seeders/                       roles and demo data – NEVER run against real data
├── resources/
│   ├── css/  tokens.css, base.css, components/*.css, themes/dark.css, print.css
│   ├── js/   app.js, pos/*, tables/*, offline/{sw-register,idb,queue,sync,status}.js
│   └── views/ layouts/{app,auth,print}.blade.php, components/ui/*, <module>/*
├── routes/  web.php, sync.php, console.php
├── lang/    en/ (rw/, fr/ later)
└── tests/   Unit/, Feature/<Module>/, Tenancy/, Parity/, Browser/ (Playwright)
```

## 3. Conventions [R]

- Controllers stay thin: authorize → validate → Action → response. No queries in views.
- Actions are named verb-noun, contain one `DB::transaction()`, lock with
  `lockForUpdate()` in the same order as the legacy code, and throw
  `BusinessRuleException` with user-facing messages.
- Money is `decimal:2` / `decimal:4` casts with arithmetic in `Money` (string/BCMath based,
  `bcmath` present [V]). There are no floats in totals.
- Every tenant model `use BelongsToOrganization`. Child models (SaleItem, Payment,
  PurchaseItem, ProductUnit, BarTable…) are reached through their scoped parent, and
  their Policies check the parent.
- Routes are named `module.action` on **plural** paths (`/products`, `/sales`,
  `/tables`), which never collide with the singular legacy module paths (`/product`).
  After a module switches, the legacy path redirects to the Laravel one.
- Blade components live under `x-ui.*` (`x-ui.button`, `x-ui.data-table`…), as in
  `docs/design/COMPONENT_LIBRARY.md`.

## 4. Legacy → Laravel file mapping (examples) [V legacy paths]

| Legacy | Laravel |
|---|---|
| `app/Services/sale_service.php::create_sale` (:22) | `Actions/Sales/CreateSale` |
| `app/Services/table_service.php::serve_draft_round` (:213) | `Actions/Tables/ServeRound` |
| `app/Services/purchase_service.php::confirm_purchase` (:78) | `Actions/Purchasing/ConfirmPurchase` + `CostingService` |
| `app/Services/cash_service.php::get_cash_summary` (:83) | `CashLedger::summary()` |
| `app/Services/report_service.php::build_*` | `Reports/*Report` |
| `app/Services/sync_service.php` | `Actions/Sync/*`, `routes/sync.php` |
| `app/validators/product_validator.php` | `Requests/Products/Store|UpdateProductRequest` |
| `app/Views/pos/index.php` + `public/assets/js/pos.js` | `resources/views/pos/index.blade.php` + `resources/js/pos/*` |
