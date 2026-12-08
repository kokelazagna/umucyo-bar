# Umucyo Bar – Frontend conventions (Laravel `platform/`)

**Since F0 (2026-12-08, D-054, P-072, P-073).** How module screens (F1–F8) are built on the
foundation. The visual rules are in [DESIGN_SYSTEM.md](DESIGN_SYSTEM.md) and
[COMPONENT_LIBRARY.md](COMPONENT_LIBRARY.md); this file covers code.

## Stack

Blade + plain CSS + vanilla JavaScript, bundled by Vite (P-011). No React, Tailwind, Radix
or shadcn package: shadcn/ui, Linear, Stripe, Shopify, Square and Toast are design
references only (P-072, P-073). New npm packages need owner approval.

## Files

| What | Where |
|---|---|
| Tokens / base / components CSS | `resources/css/tokens.css`, `base.css`, `components.css` (imported by `app.css`) |
| Layouts | `resources/views/components/layouts/{base,app,auth,print}.blade.php` → `<x-layouts.app title="…">` |
| Components | `resources/views/components/ui/*.blade.php` → `<x-ui.button>` |
| Icons | add the Lucide name to `resources/icons/build-sprite.php`, run `php resources/icons/build-sprite.php` |
| JS modules | `resources/js/ui/*.js`, wired in `resources/js/app.js` by `data-ub-*` attributes |
| API client | `resources/js/api.js` (`window.ub.api`) |
| Display formatting | `@money($x)`, `@date($d)`, `@datetime($d)`, `App\Support\View\Format` |
| Shell data and navigation | `App\Support\View\Shell::for($request)` (shared as `$shell`), items in `config/navigation.php` with their abilities; an item without a built route shows as "Soon" |
| API forms | `data-ub-api="PUT auth/profile"` + `data-ub-success="redirect|reload|swap|toast|event"` (`ui/api-form.js`); 422 errors land on their fields; `event` dispatches `ub:api-success` (detail = response) on the form for page scripts |
| Module pages (F2a) | Route names `web.<module>.*` (the `/api/v1` names are unprefixed; `F2aPosSalesTest` guards collisions); a navigation item may add `match` (e.g. `web.sales.*`) to mark sub-pages current |
| Page scripts | `resources/js/pages/<page>.js` (Vite entry), loaded with `<x-slot:head>@vite('resources/js/pages/<page>.js')</x-slot:head>`; helpers in `resources/js/lib/{format,dom}.js`; dynamic rows come from `<template>` elements filled through `data-field` |
| Shared POS parts (F2b) | The POS and the table tab share `resources/js/lib/catalogue.js` (`createCatalogue`: products, chips, search, scanner, unit picker), `lib/payment-panel.js` (`createPaymentPanel`: payment rows, debtor only while owing (D-071), `payload()`) and `lib/cash-session.js` (`createCashSession`), with the Blade partials `pos/partials/{catalogue,payment,templates,cash-session}`; the open-session dialog alone is `pos/partials/cash-session-dialog` (used by the dashboard, F3). A new selling screen reuses them instead of copying POS code |
| List pages (F4a) | `resources/js/lib/list-page.js` (`createListPage({ root, endpoint, render, noun, bulk })`) with the partials `partials/list-states` (empty, error + retry), `partials/list-pager` (the card footer: "Showing x–y of n" on the left, previous, page numbers and next on the right; shown whenever there are rows), `partials/list-size` (**rows per page** 10/25/50/100, a number field alone in the filter toolbar above the table, `$id` makes it unique) and `partials/list-bulk` (bar + confirmation). Filters, page and `per_page` live in the URL. **Search is live**: text fields reload 350 ms after the last key stroke (Enter at once), the other filters on change; list pages have no Apply button. The table takes `<x-ui.table :list-body="true">` (or `body="data-…"` for a page-script tbody) instead of a nested `<tbody>`. With `local: { search, match }` a list whose API has no text search loads all rows once (at most 1,000) and searches, filters (`[data-list-local]` fields) and pages in the page. With `bulk: { label, toggle }` the table gets a select column (header `[data-list-select-all]`) and **bulk deactivate / activate**: each selected record whose status differs is toggled through its own endpoint, one after the other, at most 25 per action. There is **no bulk delete**: records are deactivated, never deleted (CLAUDE.md §9) |
| Row actions (D-083) | The last column, headed **Actions** (`<x-ui.th class="ub-table__actions">`), holds `partials/row-actions` (`$actions` = `view`, `edit`, `toggle`; `viewButton` for a quick view; `$extra` for page-specific buttons such as the receipt): quiet icon buttons `ub-row-action` (eye, pencil, ban / circle-check) with a tooltip, named with the record by `rowActions(tr, { name, view, edit })` from `lib/list-page.js`. `[data-row-toggle]` opens the list confirmation for that one row (needs `bulk`). There is never a delete button: delete is deactivate |
| Money actions (F4c) | Dialogs that move money use `bindActionForm(form, { path, payload, onSuccess, onLost, lostText, check, explain })` from `lib/action-form.js`: the button locks and Escape is blocked while the request runs, 422 errors go under their fields, and a **lost answer** (network failure, timeout) never invites a resubmit: it says the action may have gone through and reloads the data (F4-1). `lib/cash-drawer.js` shows the till note (`renderCashNote`) and words `NOT_ENOUGH_CASH` (`cashRefusal`). A second list on one page uses `createListPage({ urlState: false })`; an API that nests its paging passes `meta: (r) => r.transactions.meta` |
| Columns and forms (F4a) | `ub-hide-narrow` hides a column below 480 px, `ub-hide-medium` below 1280 px, `ub-hide-wide` below 1600 px (detail columns of the widest lists); `ub-cell-main` + `ub-cell-sub` for a name with a second line. `ub-table--dense` tightens cells below 1280 px for wide lists. Forms put two fields per row with `ub-form-grid ub-form-grid--2` (one column below 768 px). A static error line that must survive `clearFieldErrors` carries `data-static` |
| Layout options | `<x-layouts.app :wide="true">` for full-width work screens (POS); `x-layouts.print` is always light (`fixedTheme`) |
| Galleries (local only) | `/_ui` (components), `/_ui/reference` (patterns) |

## Rules

1. **Tokens only.** No hex, rgb/hsl, raw z-index or font stacks in CSS (enforced by
   `DesignTokensTest`). A missing value is added to `tokens.css` (both themes) first.
2. **Components before pages.** A screen composes `x-ui.*` components. If a pattern repeats,
   it becomes a component and is shown in the gallery before a module uses it.
3. **No inline styles or handlers.** The HTML CSP (nonce-based, `SecurityHeaders`) blocks
   `style=""`, `onclick=""` and un-nonced scripts. Use classes and `data-ub-*` behaviours;
   a page-specific `<script>`/`<style>` must carry `nonce="{{ Vite::cspNonce() }}"`.
4. **Real data only.** Figures come from the API/report services; views never compute
   money. Money is shown with `@money` (legacy `rwf()` format), dates in Africa/Kigali.
5. **Server authority.** Hiding a control is never authorization. Every action is checked
   by the API; forms post with CSRF; `data-ub-once` prevents double submits.
6. **Accessibility.** Every control has a label; errors use `aria-invalid` and
   `aria-describedby`; status is never colour-only; icon-only buttons take `label`;
   touch targets ≥ 44 px (POS 56 px).
7. **States.** Each screen designs loading (skeleton), empty, no results, error, forbidden,
   offline/sync and success states with the shared components.
8. **Responsive.** Check 320–1920 px in both themes; only tables, chips and tab strips may
   scroll in their own container.

## Checks before a screen is accepted

```powershell
cd platform; npm run build
C:\xamp84\php\php.exe artisan test tests/Feature/Frontend
node tests/Browser/f0-review.mjs http://localhost:8000
node tests/Browser/f0-keyboard.mjs http://localhost:8000
# signed-in pages: server on the throwaway DB (see tests/Browser/f1-flows.mjs header)
node tests/Browser/f1-flows.mjs http://localhost:8001
```

The browser scripts need `php artisan serve` with `APP_ENV=local`; extend their page list
as module screens arrive.
