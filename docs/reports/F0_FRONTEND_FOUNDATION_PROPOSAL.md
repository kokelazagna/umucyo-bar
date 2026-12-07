# F0 – Frontend foundation: inspection and proposal

**Date:** 2026-12-07 · **Branch:** `phase-4-b1-laravel-foundation` (on top of `c6d20e1`)
· **Status:** proposal, **waiting for owner approval**. No code, no package and no download in
this step. Revised the same day after the owner's master prompt for F0–F8: the backend check, the
full F0–F8 plan, gaps and risks are in `docs/reports/F0_F8_FRONTEND_ASSESSMENT.md`; this file is
the exact F0 scope.

Labels: **[V]** verified on 2026-12-07, **[R]** read from the cited document, **[P]** proposal.

## 1. What F0 is

The backend B1–B12 is accepted (D-050), so the frontend may start (D-019). The roadmap
(`COMPLETE_MIGRATION_STATUS_2026-11-27.md` §10) defines **F0** as: design tokens, base CSS,
Blade layouts, the `x-ui.*` component library, both themes, and an accessibility baseline.
**F0 builds no business screen.** The app shell with real navigation and the auth screens are
F1, and the POS is F2.

The design direction was approved on 2026-11-27 (`docs/design/*`): violet primary, self-hosted
Inter, a 14 px base (POS 16 px+), a grouped sidebar plus a top bar, and a full dark theme with
light as the default. F0 implements those documents and changes none of their decisions.

## 2. Current state [V]

| Item | Fact |
|---|---|
| Laravel views | `platform/resources/views/` is **empty**; `routes/web.php` is empty on purpose; `ApiHardeningTest` checks that no web page exists yet |
| Tooling | `package.json` lists Vite 7 and `laravel-vite-plugin` 2 (skeleton), **not installed** (no `node_modules`). Node 22.19 and npm 10.9 are available. `vite.config.js` already notes "Assets are built only from F0 on" |
| Stylesheet entry | `resources/css/app.css` and `resources/js/app.js` are placeholders |
| Fonts | No self-hosted font. The legacy app loads Roboto, DM Sans and Manrope from Google Fonts |
| Icons | 20 inline SVG symbols in the legacy `app/Views/partials/icons.php`; several modules share an icon |
| Logo | The three-arc ring is inline SVG in the legacy `sidebar.php`; no shared asset |
| Manifest | `theme_color` `#7c3aed` does not match the approved primary `#6a4ae6` (BRAND §3) |
| Laravel web exposure | `platform/` answers 403 on the web server; a review needs `php artisan serve` on localhost |

## 3. Proposed scope [P]

### 3.1 Tokens and base CSS

- `resources/css/tokens.css`: every token of `DESIGN_SYSTEM.md` §3, with the `--ub-` prefix
  (primitives, semantic light and dark, type, spacing, radius, shadows, layout, z-index,
  motion, focus).
- **Themes:** light is the default. Dark applies through `[data-theme="dark"]`, or through
  `prefers-color-scheme: dark` when the user has not chosen. A tiny inline script in `<head>`
  sets the theme before the first paint (no flash). Print is always light.
- `resources/css/base.css`: reset, Inter at 14 px, headings, links, tabular numbers, the focus
  ring on `:focus-visible`, `prefers-reduced-motion`, the skip link, and print rules.
- `resources/css/components.css`: the `ub-` BEM classes of `COMPONENT_LIBRARY.md`.
- Built by **Vite** (P-011): plain CSS `@import`s and vanilla JS. No Tailwind, no framework.

### 3.2 Blade layouts

| Layout | Content |
|---|---|
| `layouts/base` | The HTML document: `lang`, meta and `theme-color`, the theme script, the skip link, landmarks, a toast region (`aria-live="polite"`) and the offline-bar slot |
| `layouts/app` | The shell frame: sidebar, top bar and main regions, with the responsive behaviour (sidebar collapse to 72 px, off-canvas drawer below 1024 px). Placeholder navigation appears in the gallery only; F1 fills the real one (navigation by role, organization switcher, user menu) |
| `layouts/auth` | A centred card for the sign-in screens of F1 |
| `layouts/print` | Light, without the shell, for receipts and reports (F2/F5) |

### 3.3 `x-ui.*` components (anonymous Blade components in `resources/views/components/ui/`)

| Group | Components |
|---|---|
| Actions | `button` (primary, secondary, tertiary, danger, danger-outline, icon-only; sizes sm/md/lg/xl; loading state that keeps the width), `link` |
| Forms | `field` (label, hint, error linked by `aria-describedby`), `input`, `money-input` (right-aligned, "RWF" suffix, `inputmode`), `quantity-input`, `select`, `textarea`, `checkbox`, `radio-group` (fieldset and legend, segmented cards for payment methods), `switch`, `date-range` (native dates and presets), `search` |
| Containers | `card`, `stat-card`, `section`, `page-header`, `modal` (native `<dialog>`, focus trap, Esc, focus returned), `drawer`, `confirm-dialog` |
| Navigation | `breadcrumbs`, `tabs` (arrow keys), `dropdown` (menu button pattern), `pagination` ("Showing 21–40 of 312") |
| Data | `table` (own scroll container, sticky header, numbers right-aligned, `caption`, `aria-sort`), `badge` (text always present), `key-value`, `timeline` |
| Feedback | `alert`, `toast` (JS API, 5 s, errors stay), `tooltip` (hover and focus), `empty-state` (empty versus no results), `success-state`, `forbidden-state`, `skeleton`, `spinner`, `error-state`, `offline-bar` (look only; its behaviour arrives with F7) |
| Brand | `logo` (full colour, monochrome, ink) from one shared SVG; `icon` from one SVG sprite |

**Vanilla JS modules** (`resources/js/ui/`): theme, dialog, drawer, dropdown, tabs and toast.
Each one is progressive: without JS the page stays usable. No business logic in views or JS.

**Formatting helpers:** a Blade `@money` (legacy `rwf()`: "1,500 RWF") and dates in
`Africa/Kigali`, so views never format by hand.

### 3.4 Component gallery (for review only)

- A **local-only** page `/_ui` that renders every component in every state (UX §7), in both
  themes. It answers **404 unless `APP_ENV=local`**, and the web server denies `platform/`
  anyway.
- It is the target of the browser review (8 widths × 2 themes, keyboard walkthrough) and of the
  automated accessibility checks. `ApiHardeningTest` is updated to check that `/` still answers
  404 and that `/_ui` answers 404 outside local.

### 3.5 Accessibility baseline

| Check | How |
|---|---|
| Contrast | **A PHP test reads `tokens.css`** and computes the WCAG ratio of every text/surface pair in both themes (text ≥ 4.5:1, UI and focus ≥ 3:1). A token change that breaks a ratio fails the suite |
| Component markup | PHPUnit render tests: labels, `aria-describedby`, `aria-invalid`, `aria-expanded`, `role="dialog"`, `scope` on table headers, `aria-current`, accessible names of icon buttons |
| Automated audit | axe-core through Playwright on the gallery, both themes (P-011; installation needs approval, Q1) |
| Manual | Keyboard-only walkthrough, 200 % zoom, 320 px reflow, reduced motion; results in `SCREEN_INVENTORY.md` (an untested check is never reported as passed) |

### 3.6 Other

- Fix the manifest and `theme-color` to `#6a4ae6` in the Laravel layout only. The legacy
  manifest stays as it is (no legacy change, Q5).
- Update `docs/design/COMPONENT_LIBRARY.md` (names `x-ui.*` instead of the planned
  `x-ub.*`, to match `TARGET_ARCHITECTURE.md`), `SCREEN_INVENTORY.md` and a new
  `docs/design/FRONTEND_CONVENTIONS.md` (file layout, how to add a component, states
  checklist).
- Report: `docs/reports/F0_FRONTEND_FOUNDATION_REPORT.md` with the quality-gate table of the
  `saas-product-design` skill and screenshots.

## 4. Not in F0

Any business screen, real navigation, sign-in pages, the organization switcher, the POS,
offline behaviour on the new frontend (F7), any route switch from legacy (F8), changes to the
legacy app's look, schema changes, and saving the theme choice per user on the server (that
needs a column; until then the choice is kept in `localStorage` only, as DESIGN_SYSTEM §4
allows for a cache).

## 5. Risks

| Risk | Mitigation |
|---|---|
| New npm packages (supply chain) | Only the packages named in Q1–Q3, exact versions in `package-lock.json`, `npm audit` in the report |
| Built files and deployment | `public/build` is created by `npm run build` and is not committed. Production then needs Node at deploy time, or a build step on the developer machine before upload; this is decided with the deployment plan (O19) |
| Design drift | Every value comes from a token; the contrast test and the gallery review catch regressions |
| A web page in a backend-only app | The gallery exists only with `APP_ENV=local`; the existing tests keep `/` at 404 |

## 6. Questions for the owner

| # | Question | Recommendation |
|---|---|---|
| Q1 | Install the dev tools: `npm install` of the Vite 7 and `laravel-vite-plugin` 2 already listed, plus `@playwright/test` and `@axe-core/playwright` (dev only), and the Playwright Chromium browser | Yes |
| Q2 | Inter: add the font through the npm package `@fontsource-variable/inter` (SIL Open Font License; the woff2 files are copied into the build and cached for offline later) | Yes |
| Q3 | Icons: one outline family from `lucide-static` (ISC licence), copying only the icons used into one SVG sprite with the licence notice; one distinct icon per module | Yes |
| Q4 | The local-only component gallery `/_ui` of §3.4, and the change to `ApiHardeningTest` | Yes |
| Q5 | Leave the legacy app's look unchanged; the new design appears only in the Laravel frontend, screen by screen (this replaces the legacy remapping planned in DESIGN_SYSTEM §5.3, which would restyle pages that are being retired) | Yes |
| Q6 | Component names `x-ui.*` and classes `ub-*` | Yes |
| Q7 | Data pattern for F1 onward (D-020): Blade renders the shell and page frame; data and actions go only through the documented `/api/v1` with the session cookie, via one small `api.js` client; web controllers serve views only. F0 prepares `api.js` but calls no endpoint | Yes |
| Q8 | Keep the repository roadmap F0–F8, with the prompt's items mapped onto it and its acceptance review added to F8 before the cutover (assessment §8) | Yes |

## 7. Acceptance criteria

The 11 criteria of `F0_F8_FRONTEND_ASSESSMENT.md` §12.
