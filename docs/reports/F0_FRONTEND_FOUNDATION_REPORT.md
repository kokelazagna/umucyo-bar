# F0 – Frontend foundation: report

**Date:** 2026-12-08 · **Branch:** `phase-4-b1-laravel-foundation` (on top of `0b5bd3e`) ·
**Status:** built (D-060), **accepted by the owner 2026-12-08 (D-061)**; nothing committed.
**Approvals:** D-054 (F0 scope, P-064…P-071), P-072 (shadcn/ui as design inspiration only),
P-073 (product references and the design reference gallery).

F0 is the shared foundation every module screen will reuse: tokens, base CSS, Blade
layouts, `x-ui.*` components, small vanilla JS modules, the API client, display
formatting, two local-only galleries and the accessibility test baseline. It has no
business screens and calls no endpoint. No database, migration, business rule or API
contract changed.

## 1. What was built

| Area | Files | Notes |
|---|---|---|
| Tokens | `platform/resources/css/tokens.css` | Every `--ub-*` value: primitives, semantic light set, full dark set (`:root[data-theme="dark"]`), type, spacing, radius 4/8/12/16 (P-072), shadows, layout, z-index, motion, focus. New this phase: `--ub-*-text` status text tokens (contrast), `--ub-font-mono`. |
| Base CSS | `resources/css/base.css` | Reset, Inter 14 px, headings, links, `:focus-visible`, `.ub-num`/`.ub-tabular`, skip link, reduced motion, print (always light). |
| Components CSS | `resources/css/components.css` | BEM `ub-` classes for shell, buttons, forms, containers, overlays, navigation, data, feedback, states, offline bar, auth/print layouts and the P-073 patterns (chart, meter, filter bar, chips, POS tiles and order, table floor). Token values only (tested). |
| Font and icons | `@fontsource-variable/inter` (self-hosted), `resources/icons/build-sprite.php` → `components/ui/icon-sprite.blade.php` | 55 Lucide icons (ISC, licence kept in `resources/icons/LUCIDE-LICENSE.txt`), one inline sprite, 11.6 KB. |
| Layouts | `resources/views/components/layouts/{base,app,auth,print}.blade.php` | `base`: no-flash theme script (nonce), skip link, sprite, toast region (`aria-live`), offline slot. `app`: grouped collapsible sidebar (off-canvas below 1024 px), top bar, theme menu, `<main id="main">`. `auth`, `print` (always light). |
| Components | `resources/views/components/ui/*.blade.php` (53 + sprite) | button, link, icon, logo, spinner, field, input, money-input, quantity-input, select, textarea, checkbox, switch, radio-group (list / segmented), date-range, search, card, stat-card, section, page-header, breadcrumbs, modal, drawer, confirm-dialog, tabs + tab-panel, dropdown + dropdown-item, theme-menu, nav-group, nav-link, pagination, table + th, badge, key-value, timeline + timeline-item, alert, toast, tooltip, empty-state (empty / no results), success-state, forbidden-state, error-state, skeleton, offline-bar; **P-073 patterns:** chart-bar, meter, filter-bar, chip, product-tile, order-line, table-tile. |
| JavaScript | `resources/js/app.js`, `resources/js/ui/{theme,nav,dialog,dropdown,tabs,toast,controls}.js`, `resources/js/api.js` | Vanilla ES modules, initialised by `data-ub-*` attributes. Theme (stored choice → server preference → `prefers-color-scheme`, prints light, emits `ub:theme` for F1), native `<dialog>` with focus return, duplicate-submit guard (`data-ub-once`), APG menu button and tabs, toasts (5 s, errors stay, pause on hover/focus), stepper, search clear, date presets, tooltips (Esc). `api.js`: `/api/v1` client with session cookie + `X-XSRF-TOKEN`, typed `ApiError` (network, 401/419 session, 403, 422). Not called in F0. |
| Formatting | `app/Support/View/Format.php`, `@money`, `@date`, `@datetime` (AppServiceProvider) | Money exactly as legacy `rwf()`: `number_format($x, 0).' RWF'` → "1,500 RWF". Dates in `Africa/Kigali`. `compact()` for chart axes only. |
| CSP for HTML | `app/Http/Middleware/SecurityHeaders.php` | JSON responses keep the strict policy unchanged (`SecurityHeaders::CSP`). HTML pages get the same policy plus a per-request nonce for `<script>`/`<style>` (`Vite::useCspNonce()`). No `unsafe-inline`; inline `style=""` and event handlers stay blocked. |
| Galleries | `routes/web.php`, `resources/views/dev/ui-gallery.blade.php`, `resources/views/dev/ui-reference.blade.php` | `/_ui` (every component and state) and `/_ui/reference` (P-073 design reference). Both answer 404 unless `APP_ENV=local`. `/` still answers 404. |
| Tests | `tests/Feature/Frontend/{DesignTokensTest,FrontendFoundationTest,ComponentRenderTest}.php`, `tests/Browser/{f0-review,f0-keyboard}.mjs` | See §4. |

## 2. Design reference gallery (P-073)

`/_ui/reference` composes the shared components into the main screens before any module
is built, so every module starts from one product language. All figures are labelled
layout samples (no invented business data reaches a real screen; real screens take
figures from report services only).

| Pattern | Inspired by | Built from |
|---|---|---|
| Dashboard: period chips, four stat cards, "Sales by day" bar chart (zero-based, round scale, text alternative), payment-method breakdown with meters, recent sales table | Stripe Dashboard | `filter-bar`, `chip`, `stat-card`, `chart-bar`, `meter`, `card`, `table`, `badge` |
| Inventory list: saved views as tabs, search + category menu + actions, stock in base unit with pack factor, status badges, row menu, pagination | Shopify Admin | `tabs`, `filter-bar`, `search`, `dropdown`, `table`, `th`, `badge`, `pagination` |
| Point of sale: search, category chips, touch tiles (stock and out-of-stock states), order panel with steppers, totals, payment method, one dominant Charge button, offline bar | Square POS | `search`, `chip`, `product-tile`, `order-line`, `radio-group` (segmented), `button` xl, `offline-bar` |
| Table floor: area chips, tiles with status in words + coloured rule (free, open tab, rounds to serve) | Toast | `chip`, `table-tile`, `badge` |
| Cash count: expected vs counted, difference as a labelled warning, session timeline | Stripe | `card`, `key-value`, `money-input`, `alert`, `timeline` |
| Shell, spacing, type, keyboard behaviour throughout | Linear | layouts, all components |

The payment methods shown are only the existing ones (cash, Mobile Money, bank, card,
credit); table states are derived from existing data (open session, draft rounds). No
branding or interface was copied from the reference products.

## 3. Changes and fixes found during the build

- **CSP:** the B12 policy (`default-src 'self'`) blocked the no-flash theme script and all
  inline styles. Fixed with nonces (above), and every inline `style=""` was removed
  (`.ub-skeleton--short`, gallery helper classes, swatches through a nonce'd `<style>`).
- **Shell:** the hamburger showed on desktop (button display rule won over the hide
  rule); the invisible mobile backdrop would have blocked clicks; the off-canvas sidebar
  could not take focus on open (visibility transition). All fixed in CSS.
- **Accessibility findings fixed:** chip count contrast on a selected chip (4.49:1 → inherits
  primary), mono logo tile in dark theme, `aria-checked` on plain buttons (now `aria-pressed`).
- **Tokens:** `--ub-chart-6` does not exist (gallery swatch removed); monospace stack
  tokenised as `--ub-font-mono`.

## 4. Test results (real output, 2026-12-08)

| Suite | Result |
|---|---|
| `tests/Feature/Frontend` (28 tests: contrast both themes, token-only CSS, defined tokens, routes 404/200, CSP nonce, formatting, component ARIA, escaping) | **28 passed** |
| Full Laravel suite (`artisan test`, `umucyo_laravel_test`) | **262 passed, 7 skipped (opt-in), 1 failed**: `ReportsDashboardParityTest`, see §6. Not caused by F0. |
| Browser matrix `node tests/Browser/f0-review.mjs` (2 pages × 8 widths × 2 themes: axe WCAG 2.0/2.1/2.2 A+AA, horizontal overflow, console/CSP errors, theme on first paint) | **32/32 passed**: 0 serious/critical axe issues, no overflow at 320–1920 px, no console errors, no theme flash |
| Keyboard walkthrough `node tests/Browser/f0-keyboard.mjs` (skip link, tabs arrows/End, menu button open/arrows/wrap/Esc focus return, modal focus trap/Esc/focus return, axe on open menu and modal, confirm focuses Cancel, toast timing, sidebar collapse persistence, mobile off-canvas open/focus/Esc, reduced motion) | **27/27 passed** |
| Pint | passed |
| Legacy (PHP 8.2, `umucyo_live1011_test`): lint, case-sensitive paths, cross-tenant, reference, console login, acceptance, render | lint OK · paths OK · cross-tenant 42/0 · reference 92/0 · login 15/0 · acceptance 31/0 · render clean |
| `npm run build` | CSS 50.7 KB (**9.5 KB gzip**, target < 40 KB), JS 10.1 KB (**3.7 KB gzip**, target < 20 KB); Inter latin 48 KB woff2 (other subsets load only when used via `unicode-range`) |

Screenshots (light and dark, 375 / 768 / 1440 px, both pages) and the full matrix
results: `docs/reports/f0-screens/` (`results.json`). Also reviewed by hand in the
built-in browser: dashboard, inventory, POS, floor and cash patterns at 1440 px and
375 px in both themes, and the theme menu.

`tests/reference/legacy_report_fingerprint.json` was saved before and restored after the
legacy runs (still only the pre-existing line-ending change).

## 5. Acceptance criteria (F0_F8_FRONTEND_ASSESSMENT §12)

| # | Criterion | Result | Evidence |
|---|---|---|---|
| 1 | Token values only | pass | `DesignTokensTest::test_component_styles_use_tokens_only` (no hex, rgb/hsl, raw z-index or font family in base/components CSS) and every `var()` defined. Remaining raw px: a few component geometries (switch 40×24, dots, toast width 380, menu min-width 200, state max-width 440, print 800, swatch 120, POS/floor tile minimums 136/140) – listed for tokenising when a second use appears. |
| 2 | All component states in both themes | pass | `/_ui` (default, hover/focus via browser, disabled, loading, error, read-only, empty, no results, success, forbidden, error, offline/syncing/attention) and screenshots in both themes |
| 3 | Contrast test | pass | text pairs ≥ 4.5:1 and UI pairs ≥ 3:1 in light and dark (`DesignTokensTest`), plus axe colour-contrast on every page/width/theme |
| 4 | Render tests (aria, labels) | pass | `ComponentRenderTest` (15 tests) |
| 5 | axe: no serious or critical issue | pass | 32/32 + open menu and modal |
| 6 | 8 widths × 2 themes, no overflow, screenshots, keyboard walkthrough | pass | matrix 32/32, `f0-screens/`, keyboard 27/27 |
| 7 | Reduced motion, colour scheme, no theme flash | pass | first-paint theme checked on all 32 runs; reduced-motion check; `prefers-color-scheme` used when no choice is stored |
| 8 | `/` 404; `/_ui` 404 outside local | pass | `FrontendFoundationTest` (testing and production envs), plus `/_ui/reference` |
| 9 | `npm run build`, size targets | pass | 9.5 KB CSS / 3.7 KB JS gzip |
| 10 | Full Laravel and legacy suites | **pass with one pre-existing failure** | see §6 |
| 11 | Quality-gate table | below | |

### Quality gates (`saas-product-design`)

| Gate | Result | Evidence |
|---|---|---|
| 1. Professional commercial SaaS look | pass (owner to confirm) | screenshots, `/_ui/reference` |
| 2. Clear visual hierarchy | pass | one h1 per page, section heads, figures first in stat cards |
| 3. Consistent with the design system | pass | token-only CSS test; shared components only |
| 4. Desktop, tablet, mobile (8 widths) | pass | matrix 32/32 |
| 5. All interaction and UX states | pass for F0 | gallery states; session-expired and sync-failed handling arrive with F1/F7 behaviour (`ApiError.isSessionExpired`, offline-bar `attention` state ready) |
| 6. Understandable without guessing | pass (owner to confirm) | words on every status, labelled controls |
| 7. Respects permissions | n/a in F0 | nav-link renders only what the page passes; server enforcement unchanged |
| 8. Accessible (WCAG 2.2 AA target) | pass | axe, contrast test, keyboard walkthrough, 44 px targets |
| 9. Business functionality preserved | pass | no backend logic changed; suites as in §4 |
| 10. Performance | pass | 13 KB gzip CSS+JS, no framework, no layout shift (skeletons keep shape) |
| 11. Offline requirements | ready, not wired | offline bar states and self-hosted font/icons; the service worker arrives in F7 |
| 12. Visual review in a real browser | pass | built-in browser review and Playwright screenshots |

## 6. Open items

1. **Pre-existing date drift in the B9 parity test** (`ReportsDashboardParityTest`). The
   normaliser `tests/parity/reports_dashboard_snapshot.php:233` turns any date within
   −8…+40 days of "today" into `T±N`. The fixed request date `2026-11-30` was `T-7` when the
   reference was generated (2026-12-07) and is `T-8` from 2026-12-08, so the committed
   reference `tests/reference/legacy_reports_dashboard_fingerprint.json` fails every later
   day. F0 touches no report code. Proposed fix (needs the owner's go-ahead because it
   changes a parity reference): normalise only dates that the fixture derives from
   today, and keep fixed request dates absolute; then regenerate the reference with
   `tests/legacy_reports_dashboard_reference.php`.
2. Throwaway databases from B13 (`umucyo_dev_b13check_test`, `umucyo_laravel_test_b13check_test`)
   still exist; deleting them needs approval.
3. `npm run dev` (Vite hot server) is not in the CSP; the galleries are reviewed with
   `npm run build`. Add the hot origin for local use only if wanted.
4. The browser scripts are Node scripts (like the legacy `offline.spec.js`), not wired
   into CI (CI runs path checks and lint only).

## 7. Not done (by design)

No business screens, real navigation, API calls, service worker changes, schema or
business-rule changes. Nothing committed or pushed.
