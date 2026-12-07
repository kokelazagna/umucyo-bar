# Frontend F0–F8: assessment before F0

**Date:** 2026-12-07 · **Branch:** `phase-4-b1-laravel-foundation` · **Status:** assessment,
**waiting for owner approval** to begin F0.

This answers the owner's "Master implementation prompt" (F0–F8), §12. It is read-only: no code,
no package, no download. Labels: **[V]** verified on 2026-12-07, **[R]** read from the cited
document.

## 1. Git state [V]

| Item | Value |
|---|---|
| Branch | `phase-4-b1-laravel-foundation` (26 commits ahead of `master`) |
| HEAD | `c6d20e1` "Docs: record the B12 commit (d305dfb) and the B10-B12 push (D-051)" |
| Remote | Same as `origin/phase-4-b1-laravel-foundation` (fetched today); nothing to push or pull |
| Working tree | Uncommitted: `DECISIONS.md` and `PROJECT_STATUS.md` (D-052), `docs/reports/F0_FRONTEND_FOUNDATION_PROPOSAL.md`, this assessment, and `tests/reference/legacy_report_fingerprint.json` (line endings only, kept out of commits on purpose) |

## 2. B0–B12: completed and accepted [V]

| Phase | Evidence | Acceptance |
|---|---|---|
| B0 prerequisites | `B0_PREREQUISITES_REPORT.md`, commit `8ada056`; migration 003 and MariaDB 10.11 applied (D-023, D-024) | Owner approvals D-021–D-024 |
| B1/B1.1 foundation | `B1_LARAVEL_FOUNDATION_REPORT.md`, `B1_1_HARDENING_REPORT.md`, `1766408` | Owner review `B1_FINAL_REVIEW_2026-12-04.md` |
| B2 models | `B2_MODELS_REPORT.md`, `05d29fc` | Committed and pushed on owner request |
| B3 identity and tenancy | `B3_IDENTITY_TENANCY_REPORT.md`, `e88d14e` | D-025 decisions; pushed |
| B4 master data | `B4_MASTER_DATA_REPORT.md`, `eaee0ca` | Owner "go" (PROJECT_STATUS) |
| B5 inventory and purchasing | `B5_INVENTORY_PURCHASING_REPORT.md`, `f41394c` | Accepted (D-026 items) |
| B6 money | `B6_MONEY_REPORT.md`, `cb5918b` | **D-027** ("B6 accepted") |
| B7 sales | `B7_SALES_REPORT.md`, `cbc0132` | **D-029** |
| B8 tables | `B8_TABLES_REPORT.md`, `2791393` | **D-032** |
| B9 reports and dashboard | `B9_REPORTS_DASHBOARD_REPORT.md`, `8e883c9` | **D-037** |
| B10 offline sync | `B10_OFFLINE_SYNC_REPORT.md`, `e2c4420` | **D-042** |
| B11 admin and platform | `B11_ADMIN_PLATFORM_REPORT.md`, `25892c7` | **D-046** |
| B12 backend acceptance | `B12_BACKEND_ACCEPTANCE_REPORT.md`, `d305dfb` | **D-050: whole backend B1–B12 accepted** |

All of it is pushed (D-051). **No open critical security or tenant defect:** C5 was closed by K1
(cross-tenant 42/42), and the B12 security review found nothing. The open items O1–O20
(`BACKEND_OPEN_ITEMS.md`) are deferred with their approvals, and none is a security defect.
**Conclusion: the backend gate is met, and F0 may start once you approve it.**

## 3. Existing frontend architecture [V]

| Area | State |
|---|---|
| Legacy app (production) | Plain PHP views (`app/Views`), `public/assets/css/design.css` (template-derived), Roboto/DM Sans/Manrope from Google Fonts, PWA (`public/sw.js`, `offline.js`, IndexedDB). It stays the working app until each cutover (F8) |
| Laravel (`platform/`) | **No views, no web routes** (on purpose until F0). Vite 7 + `laravel-vite-plugin` listed in `package.json`, not installed. Node 22.19 / npm 10.9 available |
| Decisions | D-020: Blade + `/api/v1` JSON API + Sanctum session cookies. P-011: Vite + vanilla JS + token CSS, no Tailwind or SPA, Playwright + axe-core |

## 4. Approved design documentation and assets [R]

`docs/design/`: `DESIGN_SYSTEM.md` (tokens, light/dark, Inter, 14 px, breakpoints 480–1920,
z-index, motion, focus), `BRAND_GUIDELINES.md` (violet plus the warm three-arc mark),
`COMPONENT_LIBRARY.md`, `UX_STANDARDS.md` (the 13 required states), `ACCESSIBILITY_STANDARDS.md`
(WCAG 2.2 AA), `SCREEN_INVENTORY.md`, `SAAS_PRODUCT_DIRECTION.md`. All were **approved on
2026-11-27**. Assets: the three-arc logo (inline SVG in the legacy sidebar), 20 legacy icons, PWA
icons 192/512.

**One difference with the prompt:** the prompt describes "deep navy and charcoal for structure".
The approved system uses **violet-tinted inks** (`#1f1d2b` text, `#0f0d17` dark background) with
violet as the primary colour, and no navy. The prompt itself says to respect the approved
direction, so F0 follows the approved palette. Adding navy would be a new brand decision that
needs your approval.

## 5. API coverage per module [V]

100 operations, documented in `docs/api/openapi.json`:

| Frontend need | Endpoints | Covered |
|---|---|---|
| Sign-in, sign-out, session, organization switch | `auth/login`, `auth/logout`, `auth/me`, `auth/organization` | Yes |
| Dashboard | `dashboard` (blocks per role) | Yes, **today only** (as legacy), no period filter |
| POS catalog | `sync/data` (products and units, categories, customers, cash session; legacy limit 1,000 products) | Yes. `GET /products` is for catalogue managers only |
| Checkout, history, receipt, cancel | `sales`, `sales/{id}`, `sales/{id}/cancel` | Yes (idempotent `client_id`) |
| Tables and tabs | `areas`, `tables`, `table-sessions/*` (13) | Yes |
| Products, categories, units, prices | `products`, `categories`, `product-units/*` | Yes |
| Stock, adjustments (damaged, expired, missing, returned, correction), movements | `stock/*` | Yes |
| Purchases and supplier payments | `purchases/*`, `suppliers/*` (history and balance) | Yes |
| Cash sessions (open, expected, close with variance, deposits, withdrawals) | `cash/sessions/*` | Yes |
| Expenses | `expenses`, `expense-categories` | Yes |
| Customers, debts, payments, statements | `customers/*` | Yes |
| 15 reports (the exact list of the prompt, F6), CSV/XLSX | `reports`, `reports/{slug}`, `reports/{slug}/export` | Yes. The expired report includes stock expiring within 30 days |
| Users, roles, audit, organization, export | `users/*`, `roles`, `audit-logs/*`, `organization*` | Yes |
| Platform organizations and platform audit | `platform/*` | Yes |
| Offline sync | `sync/data`, `sync/push` (legacy contract) | Yes |

## 6. Missing API contracts and blockers [V]

None blocks F0. The items below affect later phases. Each needs your decision, and some need
approved backend work. I won't change accepted backend code without your approval.

| # | Prompt item | Fact | Proposal |
|---|---|---|---|
| G1 | Password recovery and reset (F1) | No endpoint and no outgoing mail. Legacy: an owner sets a new password (`PUT users/{id}` does the same) | F1 shows "Ask your owner to reset it". Self-service needs mail and a token table (new feature, schema) |
| G2 | User profile (F1) | No self-service endpoint (`users.manage` is owner only) | Read-only profile from `auth/me` in F1; self-service changes need a small approved endpoint |
| G3 | Platform administrators management (F7) | No endpoint; platform admins are created on the command line | Leave out, or design it with its own approval |
| G4 | Dashboard period filters (F2) | The dashboard is today's figures, as legacy; periods come from the reports | Period views link to the reports |
| G5 | Card payments | The payment methods are cash, mobile money and bank; credit is the unpaid remainder on a named customer | Only these methods. **No invented payment type** |
| G6 | Subscription or plan management | Not in the backend; commercial features need product approval | Leave out |
| G7 | Sync conflict resolution | The contract is accepted, duplicate or rejected, with retry or discard | That exact model; no invented rules |
| G8 | Theme choice saved per user | No column | `localStorage` until an approved schema change |
| G9 | POS catalogue above 1,000 products | Legacy snapshot limit (kept in B10) | Kept; review if a client reaches it |

## 7. Tests and their current results [V]

The last full run was on 2026-12-07 (B12). Since then only documentation has changed.

| Suite | Result |
|---|---|
| Laravel (`umucyo_laravel_test`), including the on-demand concurrency and benchmark tests | 219 passed, 1 skipped (copy-dependent probe), 26,582 assertions |
| Legacy references, 8 fingerprints and the costing vectors | Equal on PHP 8.2 and 8.4 |
| Legacy suites | cross-tenant 42/42, reference 92/92, login 15/15, acceptance 31/31, render clean, fix tests 20/36/28/22 |
| Lint | 1 known error (`tests/_test_head3.php`, O12) |
| Frontend tests | none yet (no frontend) |

## 8. F0–F8 plan: the repository roadmap, with the prompt's coverage mapped onto it

The prompt asks to follow the official phase definitions where they exist. The repository's
roadmap (`COMPLETE_MIGRATION_STATUS_2026-11-27.md` §10) is kept, and every item of the prompt is
placed in it:

| Repo phase | Content | Prompt phase covered |
|---|---|---|
| **F0** | Design tokens, base CSS, Blade layouts and the shell frame, `x-ui.*` components, icons, both themes, states, accessibility baseline, local gallery | F0 |
| **F1** | Real app shell (grouped sidebar by role, top bar, mobile navigation, organization switcher, user menu), sign-in and sign-out, session expiry, 401/403 pages, profile (read-only, G2) | F1 |
| **F2** | POS (tablet first) and tables and tabs, receipts, sales history and cancel | F3 |
| **F3** | Dashboard | F2 |
| **F4** | Inventory, purchasing, suppliers, customers and debts, expenses, cash sessions | F4 + F5 |
| **F5** | Reports, print, CSV/XLSX exports | F6 |
| **F6** | Administration (users, roles, audit, organization, export) and the SUPER_ADMIN console | F7 (administration) |
| **F7** | Offline PWA on the new frontend (status, queue, needs attention, retry or discard) | F7 (offline) |
| **F8** | **Frontend acceptance and polish review (the prompt's F8)**, then the per-module cutover with the legacy fallback, each with its own approval | F8 + cutover |

Differences from the prompt: POS comes before the dashboard (the design docs make POS the
highest priority), and the prompt's F5 is part of F4. Each phase still ends with a report and
**stops for your acceptance** (prompt §10).

## 9. File structure and component architecture

```
platform/
  resources/css/      tokens.css, base.css, components.css, app.css (imports)
  resources/js/       app.js, api.js (fetch client: CSRF, 401/403/419/422/429), ui/ (theme, dialog,
                      drawer, dropdown, tabs, toast, tooltip), pages/<module>.js (from F1)
  resources/svg/      logo.svg, icons.svg (sprite)
  resources/views/
    layouts/          base, app (shell), auth, print
    components/ui/    the x-ui.* components (Blade, anonymous)
    errors/           401/403/404/419/500 inside the shell (F1)
    <module>/         pages from F1 on
  routes/web.php      page routes only (no business logic)
  tests/Feature/Frontend/   render, access and contrast tests
  tests/browser/      Playwright + axe (after approval)
```

**Data pattern (D-020):** a Blade page renders the shell and the page frame on the server. The
page's data and every action go through the documented `/api/v1` endpoints with the session
cookie, through one small `api.js` client (CSRF, error mapping, duplicate-submit lock). Web
controllers serve views only: no calculation, no query of business totals, no second ledger.
Permissions come from the server (`auth/me` role, the 403 answers); hiding a button is never
the protection.

## 10. Risks

| Area | Risk | Mitigation |
|---|---|---|
| Security | Web pages add a second entry point | The same `auth:sanctum` + `tenant` middleware on web routes; organization only from the session; CSRF via the XSRF cookie; Blade escaping only (`{{ }}`); no `{!! !!}` with data |
| Security | Supply chain of new npm packages | Only the approved packages, `package-lock.json`, `npm audit` in each report |
| Correctness | Totals computed in JS | Not allowed: the cart shows the server's answer after checkout; the pre-checkout preview is marked as an estimate and the server re-validates (as the legacy POS) |
| Performance | Fetch-on-load pages | Skeletons only after 300 ms, pagination everywhere, debounced search, one CSS and one JS bundle per page |
| Accessibility | Regressions | Contrast test on the tokens, render tests, axe in both themes, manual keyboard and zoom checks recorded honestly |
| Regression | Backend or legacy changes | None planned; the full Laravel and legacy suites run in every phase |
| Deployment | Built assets need Node | Decided with the deployment plan (O19) |

## 11. Exact scope of F0

As in `F0_FRONTEND_FOUNDATION_PROPOSAL.md` §3, plus three items from the prompt: a `tooltip`
component, `success-state` and `forbidden-state` components, and the responsive behaviour of
the shell frame (sidebar collapse and the mobile drawer, with placeholder navigation in the
gallery only). F0 has **no business page, no real navigation and no API call**.

## 12. F0 acceptance criteria

1. Every value comes from a token; no raw colours, sizes or z-indexes in component CSS.
2. Each `x-ui.*` component renders every state listed in `COMPONENT_LIBRARY.md`, in both themes.
3. The contrast test passes for every text and UI pair in light and dark.
4. Render tests cover labels, `aria-*`, roles and accessible names.
5. axe finds no serious or critical issue on the gallery in either theme (if Q1 is approved).
6. Browser review of the gallery at 320, 375, 390, 768, 1024, 1280, 1440 and 1920 px, in both
   themes, with no horizontal overflow (except tables inside their own scroll container),
   with screenshots and a keyboard walkthrough.
7. `prefers-reduced-motion` and `prefers-color-scheme` are respected; no theme flash.
8. `/` still answers 404; `/_ui` answers 404 outside `APP_ENV=local`.
9. `npm run build` succeeds; CSS and JS sizes are reported (target: CSS under 40 KB and JS
   under 20 KB gzipped for the foundation).
10. The full Laravel and legacy suites still pass; no backend or legacy file changes.
11. The quality-gate table of the `saas-product-design` skill, with evidence.
