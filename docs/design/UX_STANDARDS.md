# Umucyo Bar – UX Standards

**Status: Approved – 2026-11-27.** These rules apply to every screen in the
legacy PHP app and in the Laravel/Blade migration.

## 1. Application shell

- **Sidebar**: grouped navigation (suggested groups: *Sell* – Dashboard, POS, Floor &
  Tables, Sales; *Stock* – Products, Categories, Suppliers, Purchases, Stock Control;
  *Money* – Cash, Customers & Debts, Expenses; *Insights* – Reports; *Admin* – Users,
  Audit Log, Settings, Backup). It shows only what `has_role()` allows (today:
  `partials/sidebar.php`). Collapsible on desktop, off-canvas on < 1024 px.
- **Top bar**: page title and short description, breadcrumbs where they help, active
  organization, offline/sync indicator, the open cash session chip (exists in
  `partials/pagehead.php`), and a user menu with name + role.
- **Page container**: max width per screen type (data 1440 px, forms 760 px),
  consistent gutters, and one primary action at the top-right of the page header.
- Avoid extra menu items, decorative widgets and duplicate entry points.

## 2. Dashboard

- Order of importance: (1) today's sales and cash-session status, (2) alerts (low
  stock, open debts that need action, sync problems), (3) the trend (sales over the
  last 7 days – already in `dashboard/index.php`), (4) recent transactions.
- Show **only** metrics that existing services calculate: today's sales, expenses,
  outstanding debts, low-stock count/list, cash session, recent sales. Gross profit
  only after `business-logic` confirms the calculation (it is based on
  `sale_items.unit_cost`).
- Content varies by role: a cashier sees their session and sales; a stock manager sees
  stock alerts; the owner/manager sees financials.
- Use a time filter (Today / 7 days / 30 days / custom) where the service supports
  periods. Charts follow COMPONENT_LIBRARY → Charts.
- No wall of cards: at most 4 stat cards in the first row.

## 3. Point of Sale (highest priority)

- **Layout**: on tablet/desktop, a product grid on the left and a sticky order panel on
  the right. On phones, the product grid with a bottom order bar ("3 items · 4,500 RWF
  ›") that opens the order as a sheet.
- **Products**: large tiles (≥ 56 px touch, 2 lines of name, price clearly shown,
  stock hint when low or out). Category chips are horizontally scrollable; search
  focuses with `/` and filters instantly from cached data (it works offline).
- **Order**: each line has the name, unit (bottle/crate), price and a −/qty/+ stepper
  (direct typing allowed), plus a remove action that can be undone for a few seconds.
  Subtotal, discount, and a large **total** in tabular figures.
- **Customer / table**: walk-in by default; a customer or table is picked with search.
  Offline restrictions (walk-in, cash/Mobile Money only) are visible, not hidden.
- **Payment**: payment methods are large, distinct options. Amount tendered and change
  for cash. Split payments where the service supports them. Credit only for allowed
  customers, with the remaining limit shown.
- **Checkout**: one clear "Charge 4,500 RWF" button. The button is disabled during
  submit and a per-attempt idempotency key prevents duplicates. A success state shows
  the sale number, receipt and "New sale". A failure keeps the order intact and
  explains why (e.g. "Only 3 bottles left").
- **Keyboard**: `/` search, `+`/`−` quantity on the selected line, `Del` removes,
  `Ctrl+Enter` charges. Shortcuts are shown in tooltips/help.
- **Status**: online/offline/sync is always visible. Queued sales are labelled
  "Waiting to sync".
- Never trade accuracy for speed: totals, stock checks and session checks stay on the
  server.

## 4. Business management screens

Products, purchases, stock, customers & debts, suppliers, expenses, cash and users:
- **List pages**: page header (title, count, primary action), a toolbar (search,
  filters, export), the table and pagination. Filters are reflected in the URL.
- **Tables**: only the columns needed for the decision; secondary data goes in the
  detail view or drawer. Numbers are right-aligned; stock status uses a badge plus the
  number.
- **Forms**: inline validation after blur/submit, an error summary at the top for long
  forms, and focus moves to the first error. Values the user typed are kept after a
  server error.
- **Detail pages**: a summary at the top, then line items, then history (payments,
  stock movements, audit).
- **Destructive actions**: cancel, deactivate or restore always go through a
  confirmation that names the consequence. Financial records are cancelled, never
  deleted (this matches `business-logic`).
- **Exports**: Excel (`xlsx_helper.php`) / CSV use the current filters, with the
  period and organization in the file name.

## 5. Reports

- A clear period selector with presets, and a comparison period only when the service
  supports it.
- A summary first (totals), then a chart, then a detailed table with subtotals and a
  grand total.
- Print layout: the organization name, period, generated-at time and user, no
  navigation, light theme, and page breaks between sections (`print.css` is empty
  today).
- Every figure traces back to a report service function. Report the period boundaries
  in the `Africa/Kigali` time zone.

## 6. Motion and microinteractions

- Allowed: hover/press feedback (120 ms), menu/tab transitions (200 ms),
  modal/drawer/toast enter/exit (≤ 280 ms), skeleton shimmer (subtle), and a sync
  spinner.
- Not allowed: constant animation, parallax, heavy 3D, animated backgrounds in the app,
  or anything that delays an operation.
- Animate only `opacity` and `transform`. Everything respects `prefers-reduced-motion`.

## 7. Required states (every important screen)

| State | Standard |
|---|---|
| Initial loading | Skeleton matching the layout; no layout shift |
| Populated | Normal design |
| Empty | Explanation + primary next action |
| No search results | "No results for '…'" + clear filters |
| Validation errors | Inline + summary; focus on the first error |
| Permission denied | Friendly 403 page inside the shell, with a way back; no hidden-but-reachable buttons |
| Network failure | Inline error with Retry; the data entered is kept |
| Offline | Offline bar; online-only actions disabled with a reason |
| Sync pending | "N waiting to sync" counter; items marked as queued |
| Sync failure | "Needs attention" panel with reason + Retry/Discard |
| Success | Toast or success panel with the record reference |
| Destructive confirmation | Specific dialog (COMPONENT_LIBRARY) |
| Expired session | Prompt to sign in again; unsynced work is kept and continues after login |

## 8. Localization and formatting

- Currency: today `rwf()` gives `"1,500 RWF"` (0 decimals). Standard: one formatter
  function/component per type (money, quantity + unit, date, time, date-time, percent),
  driven by organization settings (currency code, decimals, locale, time zone), with
  defaults RWF / 0 decimals / `Africa/Kigali`. Don't hard-code "RWF" in views.
- Dates: one display format (`27 Nov 2026`, `27 Nov 2026, 14:05`), ISO
  `YYYY-MM-DD` in inputs and exports.
- Labels live in one place (a translation array/file, Laravel `lang/` later) so
  Kinyarwanda/French can be added without touching business logic.
- Organization name, address, TIN and phone come from settings and appear on receipts,
  report headers and the top bar.

## 9. Multi-tenant experience

- The active organization is always visible in the top bar.
- Organization switching (only if a user can belong to more than one and it is
  approved) is an explicit menu action, reloads the context, and never mixes data.
- Organization-specific branding (logo, receipt header) is used where it is approved.
- Onboarding/setup flow for a new organization: business details → first products →
  users → open the first cash session. Each step can be skipped and resumed.
- No billing or subscription UI unless that feature is approved.

## 10. Performance as design quality

- CSS + JS for a normal page should stay small: no UI frameworks, no icon fonts.
  Inline SVG sprites are already used.
- Self-host fonts with `font-display: swap`; preload the main weight.
- Lazy-load nonessential media; the login video must not block login.
- Reserve space for images, charts and skeletons (CLS ≈ 0).
- POS interactions run on cached data without network round trips until checkout.
- Every new asset needed offline is added to the `sw.js` cache with a `VERSION` bump.
