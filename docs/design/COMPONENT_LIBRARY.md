# Umucyo Bar – Component Library

**Status: Approved – 2026-11-27; implemented in F0 (2026-12-08) as Blade components
`<x-ui.*>` in `platform/resources/views/components/ui/`** (the name `x-ub.*` below was the
plan; the built prefix is `x-ui`). Every component and state is shown at `/_ui` (local
only); pattern compositions (dashboard, inventory, POS, table floor, cash count) at
`/_ui/reference` (P-073). F0 added the pattern components `chart-bar`, `meter`,
`filter-bar`, `chip`, `product-tile`, `order-line` and `table-tile`. Code conventions:
[FRONTEND_CONVENTIONS.md](FRONTEND_CONVENTIONS.md).

All values reference tokens in
[DESIGN_SYSTEM.md](DESIGN_SYSTEM.md). Class names use a `ub-` prefix (BEM:
`ub-btn`, `ub-btn--primary`, `ub-btn__icon`). Legacy classes (`btn-primary`, `panel`,
`badge-green`, …) are mapped to these during the migration. After the Laravel
migration, each component becomes a Blade component (`<x-ub.button>`), with the same
markup and classes.

Every component documents: anatomy, sizes, variants, and the states default, hover,
focus-visible, active/pressed, disabled, loading and error (where they apply), plus
accessibility notes.

## Sizes (shared)

| Size | Height | Font | Use |
|---|---|---|---|
| `sm` | 32 px | 13 px | dense tables, toolbars |
| `md` | 40 px | 14 px | default |
| `lg` | 48 px | 16 px | primary form actions, mobile |
| `xl` (POS) | 56–64 px | 16–18 px | POS keys, checkout |

## Actions

- **Button** – variants: primary (filled violet), secondary (outline), tertiary
  (ghost), danger (filled red), danger-outline, and icon-only. It supports a leading
  icon and a loading spinner. While loading or submitting it is disabled and keeps its
  width (no layout shift). The label is a verb ("Record payment"). Use one primary
  button per region.
- **Button group / split button** – for related actions; overflow goes into a dropdown.
- **Link** – violet-600, underline on hover/focus. Never used as a button for state
  changes. A POST action is always a `<button>` in a form with CSRF.

## Form controls

- **Input** – label above, optional hint, error text below (linked with
  `aria-describedby`). States: default, focus, filled, disabled, read-only and invalid
  (red border + icon + text). Font is 16 px on mobile.
- **Money / quantity input** – right-aligned, tabular numbers, currency suffix ("RWF")
  outside the editable text, `inputmode="decimal"` or `"numeric"`. Shows the unit
  (bottle/crate).
- **Select** – native `<select>` styled; a searchable combobox only when there are
  more than ~15 options (customers, products).
- **Search field** – leading search icon, clear button, debounced, `role="search"` on
  its form, and a "no results" state.
- **Checkbox / radio** – 20 px control with a 44 px hit area. Radios are grouped in a
  `fieldset` with a `legend`. Payment-method radios can show as large segmented cards.
- **Switch** – only for settings that take effect immediately.
- **Date / period picker** – native date inputs plus presets (Today, Yesterday,
  This week, This month, Custom).
- **Form layout** – one column on mobile and two on desktop when fields are short.
  Action bar at the bottom (sticky on mobile): primary on the right, cancel on its left.

## Containers

- **Card** – surface, `radius-lg`, `shadow-xs` and a border. Header (title,
  description, actions), body and optional footer. Not nested more than one level deep.
- **Stat card** – label, value (`text-3xl`, tabular), optional comparison ("vs
  yesterday") only when the data supports it, optional link to the detail. It doesn't
  use colour alone to show good/bad: there is an arrow plus text.
- **Section** – heading plus content group inside a page; use it instead of extra cards.
- **Modal** – sizes sm (400) / md (560) / lg (760). It has a title, body, footer
  actions, focus trap, Esc to close (except while submitting) and returns focus to the
  trigger. On mobile it becomes a full-height sheet.
- **Drawer** – slides from the right on desktop and from the bottom on mobile. For
  record details and filters.
- **Confirmation dialog** – states the consequence ("Cancel sale #1042? Stock and cash
  will be reversed.") with a specific button label ("Cancel sale"), never "OK". For
  high-risk actions (restore backup, cancel a paid sale) the user also has to type or
  give a reason.

## Navigation

- **Sidebar** – grouped sections (Sell, Stock, Money, Insights, Admin), icon + label,
  active state (violet-50 background, violet-600 text, 3 px indicator, and
  `aria-current="page"`). Collapsible to icons on desktop; an off-canvas drawer on
  mobile. Shows only the modules the role can access.
- **Top bar** – page title area, organization name/switcher, offline/sync indicator,
  notifications (only if there is a real source), and a user menu (name, role, theme,
  log out).
- **Breadcrumbs** – on detail and form pages deeper than one level
  (Purchases › #PO-0012).
- **Tabs** – underline style. Keyboard arrows move between tabs; the URL reflects the
  tab when it is shareable.
- **Dropdown menu** – contextual row actions ("⋯"). Keyboard accessible; destructive
  items are last and red.
- **Pagination** – "Showing 21–40 of 312", previous/next and page numbers, plus a page
  size control on large lists. It replaces `partials/pagination.php` styling.

## Data display

- **Table** – sticky header, left-aligned text, right-aligned numbers, tabular
  figures. Sortable columns show `aria-sort`. Row hover; selected row is violet-100.
  It has a row action menu. It scrolls horizontally inside its own container on small
  screens, or switches to a stacked card list on phones for key screens. Totals row in
  semibold.
- **Badge / status pill** – soft background + text + optional dot. Statuses map to
  semantic colours: completed/paid → success; partial/low stock → warning;
  cancelled/overdue/out of stock → danger; draft/open → info/neutral. The text is
  always present.
- **Key–value list** – for record details (sale, purchase, customer).
- **Timeline / history** – stock movements, audit trail and payments, in
  chronological order with the user and time.
- **Charts** – see the section below.

## Feedback

- **Alert (inline)** – info, success, warning or danger; with icon, title and text;
  optionally dismissible. Used for page-level messages. It replaces flash `.alert-*`.
- **Toast** – for non-blocking confirmations ("Sale #1043 recorded"). Bottom-right on
  desktop, bottom-centre on mobile, above the offline bar. Auto-dismiss after 5 s
  (errors stay). Announced through `aria-live="polite"`. Never the only record of an
  error.
- **Empty state** – icon/illustration, a one-line explanation and a primary next action
  ("Add your first product"). Distinct from "no search results" (offer to clear
  filters).
- **Loading** – spinner inside buttons. Skeleton loaders for cards, tables and charts
  that match the final layout, so nothing shifts. Show them only when loading takes
  longer than ~300 ms.
- **Error state** – what happened, what the user can do (Retry, Go back), and a
  reference for support. No raw PHP or SQL errors.
- **Offline / sync bar** – the existing `partials/offline_status.php` (Online / Offline
  / Syncing / N waiting / Needs attention), restyled with tokens. Its behaviour stays
  the same.
- **Tooltip** – on hover and focus, short text only, never the only way to explain a
  critical action.

## Charts and report visualizations

- Use bar charts for comparisons over days/products, lines for trends over time,
  stacked bars for payment-method mix, and simple horizontal bars for top products.
  No pie charts with more than 4 slices. No 3D, no decorative gauges.
- Every chart has a title, a period, axis labels with units (RWF, bottles), a
  zero-based value axis for bars, a legend when there is more than one series, and
  tooltips. Each chart has an accessible table alternative or summary text.
- Series colours: violet-600, amber-400, ink-600, coral-500, info; checked in both
  themes. Status colours only when the series means status.
- Lightweight rendering: server-rendered SVG or a small library added after approval.
  It must work offline if the screen is cached.
- Values come only from existing report/dashboard service functions.
