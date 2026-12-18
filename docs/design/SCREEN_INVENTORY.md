# Umucyo Bar – Screen Inventory

**Status: Baseline inventory (2026-11-27).** It lists every view in `app/Views`.
Nothing has been redesigned yet. Update the row whenever a screen changes.

Legend – **Priority**: P0 critical daily workflow, P1 frequent, P2 occasional,
P3 admin/rare. **Design**: `legacy` (current design.css look), `in progress`,
`approved`. **Gates**: quality gates from the `saas-product-design` skill; `–` means
not checked.

Roles come from `partials/sidebar.php` (the owner always has access).

## Laravel frontend (`platform/`, F0–F6b 2026-12-10)

| View | Purpose | Design | Gates | Notes |
|---|---|---|---|---|
| `components/layouts/base` | Document shell (no-flash theme, skip link, sprite, toasts) | built | F0 report §5 | nonce CSP |
| `components/layouts/app` | Sidebar (grouped, collapsible, off-canvas < 1024 px) + top bar + main | built | F0 report §5 | navigation from `config/navigation.php` (F1) |
| `components/layouts/auth`, `print` | Sign-in shell; receipts/report print (always light) | built | F1 report §5 | sign-in pages use `auth` |
| `dev/ui-gallery` (`/_ui`) | Every component and state | built | 12/12 | local only |
| `dev/ui-reference` (`/_ui/reference`) | Dashboard, inventory, POS, table floor, cash patterns (P-073) | built | 12/12 | local only, sample figures |
| `auth/login`, `forgot-password`, `reset-password` | Sign in, password recovery (F1) | built | 12/12 (F1 report §5) | guest only |
| `dashboard/index` (`/`, route `home`) | Dashboard per role: period figures, 7-day chart, cash session, open tabs, recent sales, low stock, stock (F3) | built | 12/12 (F3 report §5) | replaces the F1 home placeholder; figures only from `GET dashboard`; one day or date range (D-085); F5: the reports' period bar (Last month, This year, dates always shown), money-in-the-period and products-per-category bar charts |
| `products/index` (`/products`) | Products list: search, category, status, low stock; rows per page; bulk deactivate/activate (F4a) | built | 12/12 (F4a report §5) | manager, stock_manager, owner (`catalog.manage`) |
| `products/form` (`/products/new`, `/products/{id}`) | Product details, prices, selling units; for `settings.manage`: conversion change and history (F4a) | built | 12/12 (F4a report §5) | two fields per row from 768 px |
| `products/categories` (`/products/categories`) | Categories: add, edit, deactivate; rows per page; bulk (F4a) | built | 12/12 (F4a report §5) | |
| `suppliers/index`, `suppliers/show` | Suppliers list (rows per page, bulk) and supplier page (details, totals, purchases) (F4a) | built | 12/12 (F4a report §5) | totals from `GET suppliers/{id}/history` |
| `inventory/index` (`/inventory`) | Stock: search, status, low stock; adjust dialog with before/after preview; actions view movements, adjust (F4b) | built | F4b report §5 | manager, stock_manager, owner (`stock.manage`) |
| `inventory/movements`, `inventory/adjustments` | Stock movements (product, type, dates; links to purchases and sales) and adjustments (F4b) | built | F4b report §5 | sub-navigation as tabs |
| `cash/index` (`/cash`) | Current cash session (figures, breakdown by kind), open with suggested amount, deposit/withdrawal (`cash.deposit_withdraw`), close with counted/expected/difference preview, session history (F4c) | built | F4c report §4 | owner, manager, cashier (`cash.operate`); the close window warns about work not sent from this device (F7b) |
| `cash/show` (`/cash/sessions/{id}`) | One session: six figures, difference alert, movements, totals by kind; actions while open (F4c) | built | F4c report §4 | |
| `expenses/index` (`/expenses`) | Expenses: category and date filters, page total, new expense (category or "Other", cash drawer note) (F4c) | built | F4c report §4 | owner, manager (`expenses.manage`); new expense works offline since F7b (cash, Mobile Money) |
| `customers/index`, `customers/show` | Customers list (search, status, owing only; bulk only for `customers.toggle`) and customer page (figures, debts, payments, record payment, details; credit fields only for `customers.credit`) (F4c) | built | F4c report §4 | owner, manager, cashier (`customers.manage`) |
| `customers/statement` (`/customers/{id}/statement`) | Printable statement: period, opening balance, ledger with running balance, closing balance, owed today (F4c) | built | F4c report §4 | `x-layouts.print` |
| `reports/index` (`/reports`) | Report library: the reports the role may open, grouped Sales, Purchases and stock, Money; search (F5) | built | F5 report §4 | owner, manager (15); stock manager (6) |
| `reports/show` (`/reports/{slug}`) | One report: period presets and dates (range reports), summary figures, charts (daily/weekly/monthly sales, gross profit; top 10 for product sales, stock balance, customer debt, supplier balance; expenses by category), paged table with the server's totals, notes, Excel/CSV, print (F5) | built | F5 report §4 | figures only from `GET reports/{slug}` |
| `reports/print` (`/reports/{slug}/print`) | Print view, A4 landscape: every row of the period up to 5,000, summary, totals, notes (F5) | built | F5 report §4 | `x-layouts.print` |
| `purchases/index`, `purchases/form`, `purchases/show` | Purchases list (reference, supplier, status, dates), new purchase with lines and preview total, purchase page with confirm, record payment, cancel, print (F4b) | built | F4b report §5 | manager, stock_manager, owner (`purchases.manage`) |
| `admin/users/index` (`/admin/users`) | Users list: search, role, status; rows per page; edit and deactivate/activate (F6) | built | F6 report §3 | owner only (`users.manage`); your own row offers no toggle |
| `admin/users/form` (`/admin/users/new`, `/admin/users/{id}`) | User form: details, role, status, password; own role and status locked, another organization's account read only (F6) | built | F6 report §3 | owner only |
| `admin/audit-log` (`/admin/audit-log`) | Audit viewer: action, user and date filters, paged entries with details and IP (F6) | built | F6 report §3 | owner only (`audit.view`) |
| `admin/organization` (`/admin/organization`) | Organization: name (audited), details, plan and usage read only (F6) | built | F6 report §3 | owner only |
| `admin/export` (`/admin/export`) | Data export: one ZIP with a CSV per table, only this organization's rows (F6) | built | F6 report §3 | owner only (`organization.export`) |
| `components/layouts/platform` | Platform shell: sidebar with Organizations, platform badge, sign out (F6b) | built | F6b report §6 | separate `platform` guard, no tenant navigation |
| `platform/login` (`/platform/login`) | Platform administrator sign-in (`platform` guard) (F6b) | built | F6b report §6 | platform admins only |
| `platform/organizations/index` (`/platform/organizations`) | Every organization: search, status; rows per page; view, suspend/activate (F6b); **New organization with its first owner (D-108 step A)** | built | F6b report §6 | SUPER_ADMIN only; data from `GET platform/organizations` |
| `platform/organizations/show` (`/platform/organizations/{id}`) | One organization: status, short name, created, active members, owners; suspend/activate (F6b); **subscription card: plan, status, users against the limit, trial end, paid until, note; change (D-108)** | built | F6b report §6; D-108 browser-checked 1280/390 | SUPER_ADMIN only |
| `platform/overview` (`/platform/overview`) | Console home: organizations, new in a period, active users, trials ending, past due, inactive organizations; organizations and users by month, donuts (subscriptions, plans, activity, roles), largest organizations, coming up, newest (D-108 step B, D-113) | built | browser-checked 1440 and 390, figures matched against SQL | platform figures only |
| `platform/reports` (`/platform/reports`) | Organizations report: all, subscriptions due, sign-ups, no sign-in, near the limit; summary, two charts; search; CSV (D-108 step B, D-113) | built | browser-checked 1440 and 390 | – |
| `platform/plans` (`/platform/plans`) | Plans with users and outlets limits, status, organizations on it; new and edit, retire (never delete) (D-108 step A) | built | browser-checked 1280 (plan "Bar" added) | prices per month and per year since step C (D-116) |
| `platform/admins` (`/platform/admins`) | Platform admins: e-mail, status, last sign-in; new admin; disable/enable (not yourself, not the last) (D-108 step A) | built | browser-checked 1280 | |
| `platform/audit` (`/platform/audit`) | Platform audit log, newest first, paged (D-108 step A) | built | browser-checked 1280 | organization events listed with their organization since step B (D-111) |
| `platform/billing` (`/platform/billing`) | Invoices of every organization: outstanding and overdue, invoiced and collected in a period; status, search; new invoice (D-115 step C) | built | browser-checked 1280 and 390 | SUPER_ADMIN only; no money through the app |
| `platform/billing/invoice` (`/platform/billing/invoices/{id}`) | One invoice: lines, totals, payments, details; record payment, void invoice, void payment (D-115 step C) | built | browser-checked 1280 and 390 | voided, never deleted |
| `platform/billing/print` (`/platform/billing/invoices/{id}/print`) | Printable A4 invoice (D-115 step C) | built | browser-checked on screen; not printed on paper | seller details from `BILLING_SELLER_*` |
| `platform/profile` (`/platform/profile`) | Own name, e-mail, password, authenticator app and backup codes, theme (D-119, D-120) | built | browser-checked 1280 light, 390 dark |  |
| `platform/settings` (`/platform/settings`) | Seller on invoices, set-up fee, days until due (D-120) | built | browser-checked 390 dark |  |
| `platform/login`, `forgot-password`, `reset-password` | Second step at sign-in; recovery with link and code (D-120) | built | browser-checked 390 dark, full flow |  |
| `landing/index` (`/` for guests) | Public page: real screens in the light or dark theme with a switch, tables and orders, cash count to try, stock, reports, role table, prices, questions (D-123, redesigned D-127) | built | browser-checked 320 to 1920, both themes and the switch, reduced motion, without JavaScript, axe clean (`tests/Browser/landing.mjs`) |  |
| `landing/legal` (`/privacy`, `/terms`) | Privacy notice and terms of service, with a list of sections (D-128) | built | browser-checked 320 to 1920, both themes, axe clean (`tests/Browser/landing.mjs`) | hidden online while a text has open points |
| `auth/register-confirm` (`/register/confirm`) | Enter the 6-digit code sent to the e-mail; send a new one; change the details (D-130) | built | browser-checked 320 to 1920, both themes, axe clean (`tests/Browser/landing.mjs`) | only while a sign-up waits in this session |
| `auth/register` (`/register`) | Self sign-up: bar, owner, 14-day trial (D-123) | built | browser-checked 320 to 1920, both themes, axe clean, full flow |  |
| `account/profile` | Profile, password, appearance | built | 12/12 | |
| `errors/*`, `layouts/error` | 401, 403, 404, 419, 429, 500, 503 | built | 12/12 | 403 offers sign-out |
| `pos/index` (`/pos`) | Point of sale (F2a) | built | 12/12 (F2a report §5) | works offline since F7a (cash and Mobile Money, paid in full); opens a cash session; built from `pos/partials/*` (F2b) |
| `offline` (`/offline`) | No connection (F7a) | built | F7a report §3 | shown by the service worker; no personal data |
| `tables/index` (`/tables`) | Floor: figures strip, tables by area, open or view a tab (F2b, flat look D-127) | built | 12/12 (F2b report §5; F4b report §2c) | refreshes every 30 s; areas and tables come from Floor setup; works offline since F7b |
| `tables/tab` (`/tables/tabs/{id}`) | Table tab: rounds, serve, settle, close; manager void, move, merge (F2b). Waiter (D-102): "Send order", no cash session, payment or closing | built | 12/12 | shares the POS catalogue and payment panel; orders and cash or Mobile Money payments work offline since F7b |
| `tables/setup` (`/tables/setup`) | Floor setup (D-105): areas and tables created and renamed with the bar's own names, active/inactive, waiters given per area (several allowed) or per single table; owner and manager | built | browser-checked 1440/390 (created area "VIP lounge", table "SOFA", waiter given the area; waiter 403) | from `GET areas`, `GET tables`, `GET waiter-assignments` |
| `tables/order` (`/tables/order`) | Take an order (D-105): products first (shared catalogue), the round, then one of the member's tables (free or open bill), Send order; the waiter's home | built | browser-checked 1440/390 (waiter sees only their tables; order sent, stock and bill updated) | `POST tables/orders`, one key per attempt; works offline since F7b |
| `tables/my-orders` (`/tables/my-orders`) | My orders (D-102): period bar, orders sent, being prepared, value sent, paid on my tabs; list with time, table, items, status, value; manager/owner pick a member or everyone | built | browser-checked 390/768/1440 (Waiter report) | figures only from `GET tables/my-orders`; no costs |
| `sales/index`, `sales/show` | Sales history, sale detail and cancel (F2a) | built | 12/12 | no cost figures |
| `sales/receipt` | Receipt print (80 mm / A4) (F2a) | built | 12/12 | always light |

The legacy rows below describe `app/Views` (set aside, D-055).

## Shell and shared partials

| View | Purpose | Priority | Design | Gates | Notes |
|---|---|---|---|---|---|
| `layouts/main.php` | App shell (sidebar + main + offline bar) | P0 | legacy | – | Roboto from Google Fonts; no top bar/user menu; no skip link |
| `layouts/auth.php` | Login shell | P1 | legacy | – | Separate visual language (`login.css`, DM Sans/Manrope, video) |
| `partials/sidebar.php` | Role-filtered navigation | P0 | legacy | – | No groups, not collapsible; duplicate icons; no mobile drawer verified |
| `partials/pagehead.php` | Page title, date, cash session chip | P0 | legacy | – | Becomes the top bar/page header |
| `partials/offline_status.php` | Online/offline/sync bar + Needs attention | P0 | legacy | – | Behaviour must be preserved exactly |
| `partials/pagination.php` | Pagination | P1 | legacy | – | |
| `partials/icons.php` | SVG icon sprite | P1 | legacy | – | |
| `partials/product_unit_row.php`, `partials/purchase_item_row.php` | Repeating form rows | P1 | legacy | – | |

## Screens

| View | Module / roles | Priority | Design | Gates | Notes |
|---|---|---|---|---|---|
| `auth/login.php` | Sign in / all | P1 | legacy | – | 2.8 MB background video |
| `dashboard/index.php` | Dashboard / all roles | P0 | legacy (Laravel `dashboard/index` built, F3) | – | Stat cards, 7-day bar chart, recent sales, low stock |
| `pos/index.php` | POS / manager, cashier | **P0 – highest** | legacy | – | `pos.js`, offline selling |
| `tables/index.php` | Floor & tables / manager, cashier | P0 | legacy (Laravel `tables/index` built, F2b) | – | `draft_round.js` |
| `tables/session.php` | Table tab / manager, cashier | P0 | legacy (Laravel `tables/tab` built, F2b) | – | Rounds, tab payment (offline capable) |
| `sales/index.php` | Sales history / manager, cashier | P1 | legacy | – | |
| `sales/receipt.php` | Receipt / manager, cashier | P0 | legacy | – | Print layout |
| `cash/index.php` | Cash sessions / manager, cashier | P0 | legacy (Laravel `cash/index` built, F4c) | – | |
| `cash/session.php` | Cash session detail / manager, cashier | P0 | legacy (Laravel `cash/show` built, F4c) | – | Close + reconciliation |
| `customers/index.php` | Customers & debts / manager, cashier | P1 | legacy (Laravel `customers/index`, `customers/show` built, F4c) | – | |
| `customers/form.php` | Customer form | P2 | legacy (Laravel dialog + details form, F4c) | – | |
| `customers/statement.php` | Customer statement / debt payments | P1 | legacy (Laravel `customers/statement` built, F4c) | – | Print/export |
| `products/index.php` | Products / manager, stock_manager | P1 | legacy (Laravel `products/index` built, F4a) | – | `products.js` |
| `products/form.php` | Product + units form | P1 | legacy (Laravel `products/form` built, F4a) | – | Unit conversion rows |
| `categories/index.php` | Categories | P2 | legacy (Laravel `products/categories` built, F4a) | – | |
| `suppliers/index.php` | Suppliers | P2 | legacy (Laravel `suppliers/index` built, F4a) | – | |
| `suppliers/form.php` | Supplier form | P2 | legacy (Laravel dialog + `suppliers/show`, F4a) | – | |
| `suppliers/history.php` | Supplier purchase history | P2 | legacy (Laravel `suppliers/show`, F4a) | – | |
| `purchases/index.php` | Purchases / manager, stock_manager | P1 | legacy | – | |
| `purchases/create.php` | New purchase | P1 | legacy | – | `purchases.js` |
| `purchases/show.php` | Purchase detail, confirm/cancel/pay | P1 | legacy | – | Destructive actions |
| `stock/index.php` | Stock control | P1 | legacy | – | |
| `stock/adjust.php` | Stock adjustment | P1 | legacy | – | `adjust.js` |
| `stock/adjustments.php` | Adjustment history | P2 | legacy | – | |
| `expenses/index.php` | Expenses / manager | P1 | legacy (Laravel `expenses/index` built, F4c) | – | |
| `expenses/create.php` | New expense | P1 | legacy | – | Offline capable |
| `reports/index.php` | Reports list / manager, stock_manager | P1 | legacy (Laravel `reports/index` built, F5) | – | `reports.css` |
| `reports/show.php` | Report detail + export | P1 | legacy (Laravel `reports/show`, `reports/print` built, F5) | – | Excel export; print styles |
| `settings/index.php` | Settings / manager | P2 | legacy | – | Organization details source |
| `users/index.php` | Users / owner | P3 | legacy | – | |
| `users/form.php` | User form / owner | P3 | legacy | – | |
| `users/audit.php` | Audit log / owner | P3 | legacy | – | |
| `backup/index.php` | Backup & restore / owner | P3 | legacy | – | High-risk confirmation needed |

## Redesign order (design system approved 2026-11-27)

1. Tokens + base components + app shell (`layouts/main.php`, sidebar, page header,
   offline bar restyle).
2. POS and table tab (P0), then receipt.
3. Dashboard and cash session.
4. Lists/forms: products, purchases, stock, customers, expenses.
5. Reports + print.
6. Admin screens, then login (aligned with the new identity).

Each step is one change and is reviewed against the quality gates in a real browser
at 320–1920 px.
