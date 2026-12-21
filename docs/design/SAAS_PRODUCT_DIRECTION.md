# SaaS Product Direction

**Status: Proposal (2026-11-27).** The visual identity was **approved on 2026-11-27**
(`DESIGN_SYSTEM.md` §6). This document defines how the Laravel product applies it and
which capabilities make the product competitive. Gap-analysis priorities need owner
approval (P-012).

## 1. Positioning

ServeGrid (called Umucyo Bar until D-142) is an operations and finance platform for hospitality businesses (bars,
restaurants, hotels, lounges, multi-outlet groups) in Rwanda and the region. It is
offline-capable at the till, exact with stock and money, and multi-organization from the
start. **Promise:** "Know your stock, your cash and your profit every night, even when
the internet drops."

## 2. Application shell (Blade layout `layouts/app`)

- **Sidebar** (240 px, collapsible to 72 px; a drawer under 1024 px), grouped as
  Sell / Stock / Money / Insights / Admin and filtered by Gate abilities.
- **Top bar:** page title and breadcrumbs, the **organization switcher** (memberships;
  the current organization is always visible), a location chip (when branches are
  enabled), online/sync status, notifications (when the notification centre exists),
  and a user menu (profile, role, theme, sign out).
- **Themes:** light by default and a fully designed dark theme via tokens
  (`[data-theme]` plus `prefers-color-scheme`). Reduced motion is respected everywhere.

## 3. Blade component set (`x-ui.*`)

button, icon-button, link, input, money-input, quantity-input, select, combobox, search,
checkbox, radio-group, switch, date-range, form-field (label, hint, error), card,
stat-card, section, data-table (sortable header, sticky, totals row, empty/no-results,
row actions), pagination, badge/status-pill, alert, toast-region, modal, drawer,
confirm-dialog (consequence text, typed confirmation for high risk), dropdown, tabs,
breadcrumbs, tooltip, empty-state, skeleton, error-state, chart (server-rendered SVG:
bar, line, stacked, horizontal), offline-bar. Specs: `COMPONENT_LIBRARY.md`.

## 4. Priority experiences

| Area | Direction |
|---|---|
| POS | Tablet-first grid with a sticky order panel; 56 px+ tiles; instant search on cached data; unit chips (bottle/crate); a −/qty/+ stepper; one large "Charge" button with the amount; payment method cards; credit only within limits; an idempotent submit; a clear offline badge and "waiting to sync" |
| Tables | Floor map of areas and tables with status colour **plus** labels; tab drawer with draft round → "Serve round" (stock deducted once); settle with split payments |
| Dashboard | Role-based. Owner/manager: today's sales, gross profit (verified formula), cash session, outstanding debts, low stock, 7/30-day trend, recent activity. Cashier: own session and sales. Stock manager: alerts |
| Inventory | Base-unit clarity ("20 bottles = 1 crate"), stock status badges, movement history timeline, filters |
| Reports | Period presets, a totals summary, a chart, a detailed table with subtotals, XLSX/CSV export, print layout with organization header |
| Admin | Organization profile and settings, users and invitations, roles, audit viewer, exports, backup status |

## 5. Gap analysis

| Capability | Today [V] | Recommendation | Priority |
|---|---|---|---|
| Organization onboarding (business details → products → users → first cash session) | none | Guided, resumable wizard | **Essential (launch)** |
| Organization settings (name, TIN, address, phone, receipt footer, currency, time zone) | partial (settings page) | Per-organization settings record | **Essential** |
| Membership + organization switcher | single organization per user | `organization_user` (P-006) | **Essential** |
| User invitations | owner creates users with a password | E-mail/phone invite link with expiry (no paid provider; copyable link first) | **Essential** |
| Low-stock alerts | report + dashboard list | In-app alert badge + daily digest | **Essential** |
| Improved audit history | `audit_logs` (no org on login rows) | Org on every row, actor, before/after summary, filterable viewer | **Essential** |
| Per-organization export | whole-DB backup | XLSX/CSV export per organization | **Essential** |
| Backup monitoring | none | Last successful backup + restore-test date on the operator screen and alerts | **Essential** |
| System health | none | `/health` (DB, disk, queue, last backup) for uptime monitoring | **Essential** |
| Localization & currency config | RWF hard-coded in `rwf()` [V] | Organization currency/decimals/locale; `lang/` files | **Essential** |
| Data validation & reconciliation | manual | Nightly checks: stock = Σ movements, cash expected vs transactions, debts vs payments | **Next release** |
| Branches / multiple locations | `locations` table exists, unused in the UI [V] | Location on cash sessions, stock and sales | **Next release** |
| Advanced role permissions | 4 fixed roles | Ability-level custom roles | **Next release** |
| Notification centre | none | In-app notifications (stock, sync failures, variances) | **Next release** |
| Global search | none | Search products, customers, receipts, purchases | **Next release** |
| Import (products, customers, opening stock) | none | CSV import with preview and validation | **Next release** |
| Expiry monitoring | expired report exists [V] | Alerts N days before expiry | **Next release** |
| Organization branding | none | Logo on receipts and reports | **Next release** |
| Help & support centre | docs only | In-app help links, contextual tips | **Next release** |
| Subscription readiness | none | Plan/usage fields only; **no billing without approval** | **Future** |
| Platform admin console | none | Organization list, status, usage, support access (audited) | **Future** |
| Public API / integrations (MoMo, accounting, SMS) | none | Needs approval (paid integrations) | **Future** |
| Kitchen/bar display, reservations, loyalty | none | Evaluate with customers | **Future** |

## 6. Quality bar

Every screen passes the 12 gates of the `saas-product-design` skill, including a real
browser review at 320–1920 px, WCAG 2.2 AA where practical, Core Web Vitals (no layout
shift, fast first interaction on the POS) and both themes.
