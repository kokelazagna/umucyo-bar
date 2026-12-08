# F1 – Application shell and authentication: build report

**Date:** 2026-12-08 · **Branch:** `phase-4-b1-laravel-foundation` · **Status:** built (D-064),
**accepted by the owner (D-065)**. Nothing committed.
**Approved scope:** `F1_APP_SHELL_AUTH_PROPOSAL.md` (D-062), approved as recommended (D-063).

## 1. What was built

| Area | Result |
|---|---|
| Sign-in pages | `/login`, `/forgot-password`, `/reset-password` (guest only; a signed-in user goes to `/`). Forms post to the existing `auth/login`, `auth/forgot-password`, `auth/reset-password` endpoints through `api.js` |
| Return path | A guest opening a protected page goes to `/login?return=<path>` and comes back after sign-in. `Shell::safeReturn()` accepts only same-origin paths (no `//`, `\`, control characters, `/api/`, `/login`, ≤ 500 chars) |
| Shell | `x-layouts.app` takes everything from `Shell::for()`: user, organization, role, memberships, saved theme, navigation. Brand link, organization switcher (more than one membership), user menu (profile, sign out), session-expired dialog |
| Navigation | `config/navigation.php`: 6 groups, 16 items, each with its abilities. Filtered by `Gate` for the session membership. Unbuilt modules are disabled "Soon" items (`aria-disabled`), with the phase that brings them (D-063) |
| Home `/` | Greeting, the modules the role will get with their phase, the account summary. No figures (no invented metrics) |
| Profile `/profile` | Tabs Profile (`PUT auth/profile`), Password (`PUT auth/password`), Appearance (`PUT auth/preferences`). `#password` / `#appearance` open a tab, also from a link on the same page |
| Theme | The saved preference wins over the browser cache on every page (no flash), follows the user to other devices; sign-out clears the cached theme and sidebar state |
| Errors | HTML pages 401, 403, 404, 419, 429, 500, 503 (`layouts/error`, `x-errors.state`), no technical details. The tenant middleware's JSON 401/403 become the sign-in redirect or the 403 page for web pages (`RenderWebPageErrors`); the 403 page offers **Sign out** when signed in, so a suspended organization is not a dead end |
| Session expiry | `api.js` dispatches `ub:session-expired` on 401/419; the dialog offers "Sign in again" with the current page as return path. The CSRF cookie is fetched before the first write |
| Forms | `ui/api-form.js`: `data-ub-api="METHOD path"`, success modes redirect / reload / swap / toast, 422 errors on their fields (`aria-invalid`, `aria-describedby`, cleared as soon as the field changes), other errors in the form alert, double-submit guard |

No API route, controller rule, schema, migration or business logic changed. `bootstrap/app.php`
only adds the guest and signed-in redirects for web requests (API requests keep their JSON 401).

## 2. Files

New: `app/Support/View/Shell.php`, `app/Http/Middleware/RenderWebPageErrors.php`,
`config/navigation.php`, views `auth/{login,forgot-password,reset-password}`, `home`,
`account/profile`, `errors/{401,403,404,419,429,500,503}`, `components/layouts/error`,
`components/errors/state`, `components/ui/{user-menu,org-switcher,session-dialog,password-input,form-alert}`,
`resources/js/ui/{api-form,account}.js`, tests `tests/Feature/Frontend/F1ShellAuthTest.php`,
`tests/Browser/f1-seed.php`, `tests/Browser/f1-flows.mjs`, screenshots `docs/reports/f1-screens/`.

Changed: `routes/web.php`, `bootstrap/app.php`, `AppServiceProvider` (view composer for the shell),
`layouts/{base,app}`, `ui/nav-link` (disabled "Soon" item), `components.css` (shell and account
section, `.ub-hide-narrow`), `api.js` (CSRF cookie, session-expired event), `ui/theme.js` (saves to
the server), `ui/tabs.js` (hash, `hashchange`), `app.js`, icon sprite (+ eye, eye-off, key-round,
mail, palette; 60 icons). Two older guard tests that asserted "`/` has no page"
(`ApiHardeningTest`, `FrontendFoundationTest`) now assert the F1 contract (guest → sign-in).

Build: CSS 9.89 KB gzip, JS 5.24 KB gzip (F0: 9.5 / 3.7 KB).

## 3. Tests (real results, 2026-12-08)

| Suite | Result |
|---|---|
| `tests/Feature/Frontend/F1ShellAuthTest.php` | **12 passed** (121 assertions): guest redirects with return; safe return path; signed-in user away from sign-in; shell for the session member; navigation per role (owner 16, manager 12, cashier 6, stock manager 6; one link, the rest "Soon"); switcher lists own memberships only and a foreign membership id is refused (403); switching changes shell and navigation; suspended organization → 403 page with sign-out; deactivated user → signed out, sign-in redirect; error pages without technical details; API JSON answers unchanged; nonce CSP, no inline handlers or styles |
| Frontend + hardening (`tests/Feature/Frontend`, `ApiHardeningTest`) | **49 passed** (330 assertions) after the two guard-test updates |
| Full Laravel suite (before the guard-test update) | 272 passed, 7 skipped, **3 failed**: the two guard tests above (expected, now updated and passing) and `ReportsDashboardParityTest` – the **pre-existing B9 date drift** (F0 report §6.1), not caused by F1 |
| Browser `f1-flows.mjs` on `umucyo_f1_browser_test` | **35/35** flow and keyboard checks; **80/80** matrix (login, forgot, home, profile, 404 × 8 widths × 2 themes: axe WCAG 2.2 AA tags no serious/critical, no horizontal overflow, no console/CSP errors, correct theme) |
| F0 regression `f0-review.mjs` / `f0-keyboard.mjs` | 32/32 and 27/27 |
| Legacy (PHP 8.2, `umucyo_live1011_test`) | lint and path checks OK; cross-tenant 42/0; reference 92/0; login 15/0; acceptance 31/0. The uncommitted fingerprint file was saved and restored |

Flows covered in the browser: wrong password (generic message), return path, owner navigation,
profile save and server validation error, theme saved and applied in a second browser,
organization switch and back, expired session dialog with return link, sign out (session and
cached theme cleared), suspended-organization member refused, forgot password → reset link from
the mail log → new password → sign in (stock-manager navigation). Keyboard: initial focus, Tab
order, password toggle with Space, Enter submits, skip link, account menu (Enter, arrows,
Escape returns focus), profile tabs with arrows, Tab into the panel.

Not run: the seed script's refusal branch against a non-throwaway database (the refusal is the
first statement after boot; running it against `umucyo_dev` was deliberately not done).

## 4. Visual review (built-in browser, port 8001)

Sign-in (light), home (desktop and 375 px with the drawer open), profile appearance (dark), user
menu and toast checked by hand. Fixed during the review: field errors stayed visible after the
user corrected the field; the two account-card buttons had different styles; at 375 px the modules
table cut the status badge (the secondary "Area" column now hides below 480 px). Screenshots at
375 / 768 / 1440 px in both themes: `docs/reports/f1-screens/`.

## 5. Quality gates

| # | Gate | Result |
|---|---|---|
| 1 | Professional SaaS look | pass – screenshots |
| 2 | Visual hierarchy | pass |
| 3 | Design-system consistency | pass – tokens only (`DesignTokensTest`), shared `x-ui` components |
| 4 | Desktop, tablet, mobile | pass – 80/80 matrix |
| 5 | States | pass – loading (busy buttons), validation, form error, success swap/toast, forbidden, not found, expired session, suspended organization, offline errors from `api.js` |
| 6 | Understandable workflow | pass |
| 7 | Permissions | pass – navigation from abilities; server checks unchanged |
| 8 | Accessibility | pass – axe, keyboard walkthrough |
| 9 | Existing behaviour | pass – API JSON answers and all suites (apart from the pre-existing B9 drift) |
| 10 | Performance | pass – 9.89 / 5.24 KB gzip, one shell query set per request (memoised) |
| 11 | Offline | not applicable in F1 (offline POS arrives in F2/F3); sign-out clears local data |
| 12 | Real browser review | pass – §4 |

## 6. Testing links

- `http://localhost:8000/login` – `umucyo_dev`, sign in with your own development account.
- `http://localhost:8001/login` – the throwaway `umucyo_f1_browser_test` (seeded users
  `f1_owner` with two organizations, `f1_manager`, `f1_cashier`, `f1_stock`, `f1_closed`; test
  password in `platform/tests/Browser/f1-seed.php`).
- Galleries: `http://localhost:8000/_ui`, `http://localhost:8000/_ui/reference`.

## 7. Open items for the owner

1. Accept F1 (then commit on request).
2. Push of F0 `3d2b397` (asked, not answered).
3. B9 parity date drift fix (changes the parity reference; needs approval).
4. Deleting the throwaway databases (`umucyo_f1_browser_test`, the B13 check copies) needs approval;
   they are left in place.
