# Super admin (platform owner): console pages, high-level reports and billing – proposal

Date: 2026-12-14. Status: **decisions taken 2026-12-14 (D-108): Q1+Q2 build steps A and B; Q3 platform figures only; Q5 only Suspend blocks access; Q4 billing: the owner asked for a price proposal first (§8); **prices approved 2026-12-14 (D-109)**. **Steps A and B built and accepted (D-110–D-113); step C billing approved (D-115) and built 2026-12-15 (D-116), accepted (D-117).**
Labels: [V] verified in the code or database on 2026-12-14, [R] recommendation, [A] assumption.

## 1. What the owner asked (2026-12-14, chat)

> "remaining user is super admin who is the owner of the system which will manage organizations,
> billing or subscriptions and other high level reports"

The super admin runs the SaaS business (the bars are its customers). They never work inside a bar.

## 2. What exists today [V]

The super admin is a separate identity (`platform_admins`, guard `platform`, sign-in `/platform`, P-017). Platform
actions run without an organization context and are audited as platform events (`audit_logs.organization_id` NULL).

| Area | API (`/api/v1/platform/*`) | Console page | Notes |
|---|---|---|---|
| Organizations: list, search, show, suspend, activate | yes (B11) | yes (F6b) | owners and active member count shown |
| Create an organization with its first owner | yes (B11, `POST organizations`) | **no** | API only |
| Platform admins: list, add, disable, enable | yes (B13) | **no** | the first admin is created by an operator command |
| Plans (code, name, max users, max outlets, active/retired) | yes (B13) | **no** | no prices; `max_locations` not enforced (O23) |
| Subscription per organization (plan, `trial`/`active`/`past_due`/`cancelled`, trial end, period end, notes) | yes (B13) | read-only plan on the organization page | informational: access is blocked only by suspension (O24) |
| Platform audit log | yes (B11) | **no** | |
| Figures across organizations | **no** | **no** | nothing aggregates over organizations |
| Billing (invoices, payments, reminders) | **no** | **no** | no prices, no payment provider (D-055) |
| Full database backup and restore | **no web API, by design** | – | operator CLI/cron only (D-010, P-007) |

Data at hand for figures without opening a bar's books: `organizations` (status, created_at), `organization_subscriptions`,
`plans`, `organization_user` (active members), `users.last_login_at`, platform `audit_logs`.

## 3. Proposal in three steps [R]

Each step is reviewed and accepted on its own. Step A needs no schema change. Step B needs one read-only endpoint.
Step C is a new commercial feature and needs a product decision first (CLAUDE.md §11, §17).

### Step A – Console pages over the existing API (no API or schema change)

The console gets its own sidebar (it has one page today): **Overview** (step B), **Organizations**, **Plans**,
**Platform admins**, **Audit log**.

1. **Organizations → New organization**: form with the organization name and the first owner (name, username, e-mail,
   temporary password). It uses `POST platform/organizations`. The owner changes the password at first sign-in.
2. **Organization page → Subscription card**: plan, status, trial end, period end and a note, edited through
   `PUT platform/organizations/{id}/subscription`. A clear notice that the status does not block access; only
   **Suspend** does.
3. **Plans**: a table (code, name, max users, max outlets, active/retired, number of organizations) with add and edit.
   Plans are retired, never deleted. No price column (see step C).
4. **Platform admins**: a table (name, username, e-mail, status, last sign-in) with add, disable and enable. You
   cannot disable yourself or the last active admin (the API already refuses both).
5. **Audit log**: platform events (organization created, suspended, activated, plan changed, admin added…), searchable,
   with paging.

### Step B – Overview and high-level reports (one new read-only endpoint)

`GET platform/overview?period=…` (new, platform guard, read-only) answers only **platform figures**:

| Figure | Source |
|---|---|
| Organizations: total, active, suspended; new in the period | `organizations` |
| By subscription status: trial, active, past due, cancelled; trials ending in the next 14 days | `organization_subscriptions` |
| By plan | `organization_subscriptions`, `plans` |
| Organizations near their plan's user limit (≥ 80 %) | `organization_user` (active), `plans.max_users` |
| Active members in total; organizations with no sign-in for 14 days or more (at risk) | `organization_user`, `users.last_login_at` |
| Sign-ups per month (chart, last 12 months) | `organizations.created_at` |

Reports, using the same period bar, tables and Excel/CSV export as the bar reports (F5):
**Organizations** (one row each: status, plan, subscription status, trial or period end, members, last sign-in,
created), **Subscriptions due** (trials and periods ending soon, past due) and **Sign-ups**.

Business figures from inside the bars (sales, stock, cash) are **not** included unless you decide otherwise (Q3).
They belong to each bar, and today the super admin never sees them. If you want them, the safest form is a count of
sales and an activity date per organization, without amounts or customers.

### Step C – Billing (product decision first)

Two ways, in order of cost and risk:

1. **Billing records kept by hand** [R first]: prices on plans (RWF per month), an invoice per organization per period
   (number, amount, due date, status issued/paid/void, never deleted), and a payment entered by the super admin
   (date, method such as Mobile Money or bank transfer, reference). Optional e-mail reminders before the due date. It
   needs new tables (schema change), new endpoints and pages. No money passes through the system.
2. **Online payment** (Mobile Money / card through a payment provider): the bar pays in the app and the subscription
   renews automatically. It needs a provider contract, webhooks, secrets, legal terms and much more testing. Later.

In both cases the subscription status could follow the invoices, but **access would still only be blocked by Suspend
unless you decide otherwise (Q5)**.

## 4. What each user does (the full list, with the super admin)

| Role | Works on |
|---|---|
| **Super admin (platform owner)** | Organizations (create, suspend, activate), plans and each organization's subscription, platform admins, the platform audit log, platform figures and reports; billing after step C. Never inside a bar's sales, stock or cash |
| **Owner** | Their bar: everything a manager does, plus users and roles, audit log, organization name, data export |
| **Manager** | Runs the day: floor setup and waiters, POS, tabs (void, move, merge), discounts, cash, customers, expenses, products, stock, purchases, reports |
| **Cashier** | Counter sales, own cash session, payments on tabs and closing tabs, customers' debt payments |
| **Waiter** | Orders on their own tables (products first), My orders; no payments |
| **Stock manager** | Products, suppliers, stock, purchases, stock reports |

## 5. Security and tenancy [R]

- Every new page and endpoint is on the `platform` guard only; a bar user (even an owner) gets 401/403.
- Platform figures are counts over the organization tables, never rows from a bar's business tables (Q3 decides
  otherwise). Cross-tenant tests: a bar owner cannot call any platform endpoint; overview numbers match direct counts.
- Every change (organization, plan, subscription, admin, invoice) is written to the platform audit log.
- No database backup or restore in the web console (D-010).
- Invoices and payments (step C) are append-only: void, never delete.

## 6. Estimate [A]

| Step | Work | Days |
|---|---|---|
| A | 5 console pages, console navigation, tests, browser review | 3–4 |
| B | overview endpoint, overview page, 3 reports with export, tests | 3–4 |
| C1 | billing records: migration, endpoints, pages, reminders, tests | 5–8 |
| C2 | online payment | not estimated before a provider is chosen |

## 7. Decisions for the owner

| # | Question | Options | Recommendation |
|---|---|---|---|
| Q1 | Build step A (console pages over the existing API)? | a) yes b) later | a |
| Q2 | Build step B (`GET platform/overview` and the platform reports)? | a) yes b) later | a |
| Q3 | May the super admin see figures from inside the bars? | a) no, platform figures only b) sales count and last activity per bar, no amounts c) sales totals per bar | a (b if you need to see which bars really use the app) |
| Q4 | Billing | a) records kept by hand first (C1) b) online payment (C2) c) not now | c now, a when you have prices |
| Q5 | Should a past-due or cancelled subscription block access by itself? | a) no, only Suspend blocks (as today) b) block after a grace period | a |
| Q6 | Plan prices | your prices per plan in RWF, needed for step C only | – |

## 8. Price proposal for the Rwandan market (owner's request, 2026-12-14) [R]

### 8.1 What the market charges (read 2026-12-14)

| Product | Kind | Price per month | Source |
|---|---|---|---|
| Barteq Starter | bar POS, 1 branch, up to 5 staff, cash closing, debts | **RWF 70,000** | barteq.rw pricing section [V, read in the browser] |
| Barteq Growth | up to 3 branches, unlimited staff, advanced stock, margins, expenses | **RWF 120,000** | barteq.rw [V] |
| Barteq Intelligence | unlimited branches, forecasting, API | **RWF 150,000** | barteq.rw [V] |
| MySystem entry plan | general shop POS and stock, 2 users | RWF 25,000 | search summary of mysystem.rw [A: page not read in full] |
| Posterita paid tier | cloud POS, billed in USD | about RWF 25,650 | search summary of posterita.com/rw [A] |
| Higura RUN | shop POS and stock | RWF 18,500 | search summary of higura.com [A] |
| Market guide | software subscriptions in Rwanda; full restaurant packages | RWF 25,000–75,000; RWF 75,000–150,000 | blog.slantco.com [A] |

All of them offer a free trial (Barteq: 14 days). Kayko publishes no prices [V: none found].

### 8.2 Where Umucyo Bar stands

Strong for bars: POS with units (bottle, pack, crate), table tabs and rounds, the **waiter role with areas**, cash
sessions with counted/expected/difference, customers and debts, purchases and weighted-average cost, 15 reports with
Excel/CSV, offline sales. Missing today, which a Rwandan buyer will ask about: **RRA EBM integration** (fiscal receipts),
multi-branch (`locations` exists, not used, O23), e-mailed closing reports, Mobile Money collection.
So the entry price should sit **below Barteq Starter** and **above the generic shop tools**.

### 8.3 Proposed plans

| Plan (code) | For | Limits (`plans.max_users`, `max_locations`) | Per month | Per year (2 months free) |
|---|---|---|---|---|
| **Trial** (`trial`) | every new organization, 14 days | 5 users, 1 outlet | free | – |
| **Bar** (`bar`) | a single bar | up to 5 users, 1 outlet | **RWF 45,000** | RWF 450,000 |
| **Bar & Restaurant** (`bar_restaurant`) | bars with tables and waiters | up to 15 users, 1 outlet | **RWF 75,000** | RWF 750,000 |
| **Group** (`group`) | several outlets | unlimited users, several outlets | **RWF 120,000** | RWF 1,200,000 |

- **Group is not sold until branches exist** (O23); until then it would only be a larger user limit.
- Optional **set-up and training**, one time: **RWF 50,000** (products and prices loaded, staff trained on site in Kigali).
- **VAT:** the prices exclude VAT; if the business is VAT-registered, 18 % is added (Rwanda's standard rate). Confirm
  this with your accountant [A].
- When EBM integration exists, it may justify +RWF 10,000–15,000 per month or a move of the Bar plan to RWF 55,000 [R].
- The user limits already exist in `plans` (B13); prices need a price column (step C, a schema change).

### 8.4 Decisions on prices – approved 2026-12-14 (D-109, owner: "Approve prices"): P1–P4 as recommended

| # | Question | Recommendation |
|---|---|---|
| P1 | Approve the plans and prices in §8.3 (or give yours) | approve, Group held until branches exist |
| P2 | Free trial length | 14 days, like the market |
| P3 | Yearly price with 2 months free | yes |
| P4 | Prices shown with or without VAT | without VAT, "+18 % VAT if applicable" |

Sources: [Barteq](https://barteq.rw/), [MySystem](https://www.mysystem.rw/), [Posterita Rwanda](https://www.posterita.com/rw),
[Higura](https://www.higura.com/), [Restaurant POS pricing in Africa](https://blog.slantco.com/restaurant-pos-pricing-in-africa/),
[Best POS software in Rwanda (InkeepX)](https://inkeepx.com/best-pos-software-in-rwanda).

## 9. Step A built (D-110, 2026-12-14) [V]

- Console navigation: Organizations, Plans; Administration: Platform admins, Audit log.
- **New organization** dialog on the organizations list (business name, short name filled from the name, first owner with a
  temporary password), over `POST platform/organizations`; opens the new organization.
- **Subscription card** on the organization page (plan, status, users against the plan limit in warning colour when reached,
  trial end, paid until, note) with a Change dialog over `PUT platform/organizations/{id}/subscription`.
- **Plans** page (`/platform/plans`): add, edit, retire; prices not stored (D-109).
- **Platform admins** page (`/platform/admins`): add, disable, enable; your own row and the last active admin cannot be disabled.
- **Audit log** page (`/platform/audit`): platform events, paged.
- No API or schema change. Test platform account `f1_superadmin` added to `tests/Browser/f1-seed.php` (throwaway database only).
- Tests: `F6bPlatformConsoleTest` +2 (pages platform-only, markup the scripts need).
- Found: organization events (created, suspended, activated, plan changed) are written to the organization's own audit log, so
  the platform audit page does not list them. Step B's endpoint should list events whose details carry `platform_admin_id`
  across organizations (read-only, platform guard).

## 10. Step B built (D-111, 2026-12-14) [V]

- `GET platform/overview?from&to` (platform guard, read-only): organizations (total, active, suspended, new in the period),
  subscriptions by status plus trials and paid periods ending within 14 days, organizations per plan, active users,
  organizations at 80 % or more of their plan's users, active organizations without a member sign-in for 14 days, sign-ups
  per month for 12 months. Period: default this month; not after today; at most one year. Platform figures only (Q3).
- `GET platform/reports/organizations?view=all|due|signups&q&from&to&format=csv`: one row per organization (plan,
  subscription, end date, users and limit, last sign-in, created), at most 5,000. The CSV prefixes cells that would start a
  spreadsheet formula with an apostrophe (organization names are typed by people).
- `GET platform/audit-logs?scope=all`: adds `organization_create`, `organization_suspend`, `organization_activate` and
  `subscription_update` rows written with no tenant user, with `organization_name`; tenant users' events stay out.
- Pages: Overview (now the console home after sign-in) and Reports; the Audit log page has an Organization column.
- Tests: `PlatformOverviewTest` (6: guard, figures as differences, period checks, report views, CSV safety, audit scope),
  `F6bPlatformConsoleTest` updated; API routes 126.
- Not built: billing (step C, needs approval). The bar reports' CSV has no formula guard (open item O27).

## 11. More data and charts (D-113, accepted, 2026-12-14) [V]

- Overview: users added per month; donuts for subscriptions, plans, activity (last staff sign-in) and users by role;
  ten largest organizations by users; Coming up (trials and paid periods ending in 30 days); five newest organizations.
- Reports: summary figures (organizations, users, users per organization, on a plan, suspended), users-per-organization
  chart, subscriptions donut; new views "No staff sign-in for 14 days" and "Near the user limit".
- Still platform figures only; no revenue figure, because plan prices are not stored (billing, step C, not approved).

## 12. Step C built: billing records (D-115, D-116, 2026-12-15) [V]

- **Records only.** The super admin issues invoices and records payments received outside the app (cash, Mobile Money,
  bank, card). Online payment (C2) is not built.
- **Schema** (migration `2026_12_14_000002`, copies only): `plans.price_monthly`, `plans.price_yearly`,
  `platform_invoices`, `platform_invoice_lines`, `platform_invoice_payments`. The live database does not have it (O28).
- **Invoice:** one plan period (month or year, at the plan's current price) and, once per organization, the set-up fee.
  Periods cannot overlap. The number is `UB-YYYY-0001`. Due 14 days after issue unless another date is given.
- **Payment:** at most the balance; an identical payment within a minute is refused. When the balance reaches 0 the
  invoice is paid, the subscription becomes Active and "Paid until" moves to the end of the invoice period.
- **Overdue:** `umucyo:billing:mark-overdue` (daily, 06:00) sets trial and active subscriptions with an overdue invoice to
  Past due. Access is never blocked by it. It needs the Laravel scheduler (cron) on the server.
- **Corrections:** an invoice without recorded payments, or a payment, can be voided with a reason; nothing is deleted.
  Voiding a payment reopens a paid invoice but leaves the subscription as it is: the super admin corrects it by hand.
- **Pages:** Billing, invoice page, printable invoice, an Invoices card on the organization page, billing figures on the
  Overview. Seller details on the printed invoice come from `BILLING_SELLER_NAME`, `_ADDRESS`, `_PHONE`, `_EMAIL`, `_TIN`.

## 13. Account, security and settings built (D-119, D-120, 2026-12-15) [V]

- **Account:** theme and user menu in the top bar; Profile with name, e-mail, password, security and appearance.
- **Second step:** optional authenticator app (RFC 6238; the QR code is drawn in the browser, no outside service), ten
  one-time backup codes, every code usable once, five wrong codes per 15 minutes per administrator.
- **Forgotten password:** the link (30 minutes, once) and a code. The answer never shows whether an account exists. An
  account without the app gets an e-mail saying recovery is not set up.
- **Last resort:** `php artisan umucyo:platform-admin:recover --username=…` on the server sets a new password and turns the app off.
- **Settings:** seller details print on every invoice, also on older ones printed again; the set-up fee and the days until
  due apply to new invoices only. They replace the `BILLING_SELLER_*` values once saved.
