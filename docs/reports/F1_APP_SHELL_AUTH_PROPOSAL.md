# F1 – App shell, sign-in and account: proposal

**Date:** 2026-12-08 · **Branch:** `phase-4-b1-laravel-foundation` (on top of `3d2b397`, F0) ·
**Status:** proposal, **waiting for owner approval**. Nothing built.
**Scope source:** `F0_F8_FRONTEND_ASSESSMENT.md` §8 (F1 row), updated for B13: password
recovery (G1) and self-service profile (G2) now have endpoints, so F1 uses them instead of the
read-only fallback planned before B13.

## 1. Goal

The first real pages of the new frontend: a person can sign in, see the shell with the
navigation their role allows, switch organization, manage their own profile, password and
theme, recover a forgotten password, and sign out. Errors and an expired session are handled
everywhere. No business module screen yet (POS is F2).

## 2. Verified inputs (API already accepted, B3/B13)

| Need | Endpoint |
|---|---|
| CSRF cookie | `GET /sanctum/csrf-cookie` |
| Sign in / out | `POST /api/v1/auth/login`, `POST /api/v1/auth/logout` |
| Who am I, current organization, role, usable memberships | `GET /api/v1/auth/me` (`SessionPayload`) |
| Switch organization | `POST /api/v1/auth/organization` |
| Profile | `GET/PUT /api/v1/auth/profile` |
| Own password | `PUT /api/v1/auth/password` |
| Theme preference | `GET/PUT /api/v1/auth/preferences` |
| Password recovery | `POST /api/v1/auth/forgot-password`, `POST /api/v1/auth/reset-password`; the e-mail link already points to `/reset-password?token=…&email=…` (`PasswordResetLink`) |
| Role checks | `Gate` abilities from `App\Support\Auth\Abilities` (from the current membership) |

## 3. Pages and routes (`routes/web.php`)

| Route | Layout | Who | Content |
|---|---|---|---|
| `/login` | auth | guests | Username or e-mail, password, show/hide password, "Forgot password?"; errors for wrong credentials, suspended user/organization (403), too many attempts (429) |
| `/forgot-password` | auth | guests | E-mail field; always the same neutral confirmation (no account enumeration) |
| `/reset-password` | auth | guests | New password + confirmation from the e-mailed link; expired/invalid token state |
| `/` | app | members | **Home** (F1 only): greeting, organization and role, and the module list the role will get, each marked "Arrives in F2…F6" (no figures). From F3 on, `/` becomes the dashboard |
| `/profile` | app | members | Tabs: Profile (name, e-mail), Password (current + new), Appearance (Light/Dark/System, saved to the server and the local cache) |
| errors | app or auth | – | 401, 403 (forgotten-state), 404, 419 (session ended), 429, 500 (error-state with a reference), 503 (maintenance) |

**Data pattern (D-020, unchanged):** the server renders the shell (user, organization, role and
navigation come from the session on the server). Forms submit through `api.js` to the
existing `/api/v1` endpoints; web routes contain no business logic.

## 4. Shell behaviour

- **Navigation by role:** one `config/navigation.php` list (group, label, icon, route, ability).
  The server shows an item only if `Gate::allows(ability)` for the current membership. Items
  whose page is not built yet are shown **disabled with a "Soon" badge** (so you can test the
  full shell per role); each later phase switches its items on. *Alternative (your choice):*
  hide unbuilt items until their phase.
- **Top bar:** page title, organization switcher (only when the user has more than one usable
  membership; switching reloads the page), theme menu, user menu (profile, sign out).
- **Session expiry:** a 401/419 from any API call opens a "Your session has ended" dialog with
  "Sign in again" (returns to the same page afterwards); a full-page navigation while signed
  out redirects to `/login?return=…` (same-origin paths only, no open redirect).
- **Sign out:** `POST auth/logout`, clears the theme/sidebar caches that are user-specific,
  back to `/login`. (The offline queue does not exist on the new frontend before F7.)
- **Guest redirects:** web pages redirect guests to `/login`; the API keeps answering JSON 401
  exactly as today (one small change in `bootstrap/app.php` `redirectGuestsTo`, web only).

## 5. Security and tenancy

- Web pages use the same session guard and `tenant` middleware as the API; organization only
  from the session (CLAUDE.md §7). The switcher lists only `auth/me` memberships; the API
  still validates the switch.
- Every form uses the XSRF cookie; Blade escaping only; nonce CSP from F0; return URLs
  restricted to same-origin paths.
- No change to authentication rules, roles, password policy or rate limits.
- Tests: guest redirect, role-based navigation for all four roles, suspended user/organization,
  cross-organization switch refused, return-URL rejects external URLs, error pages render
  without leaking details.

## 6. Tests and review

- Laravel feature tests for the web routes and navigation (as §5), render tests for the
  new components (user menu, switcher, session dialog).
- Playwright: sign-in → home → profile edit → theme saved → organization switch → sign out;
  expired-session recovery; forgot/reset password with the `array`/log mailer; axe and
  overflow at 8 widths × 2 themes; keyboard walkthrough.
- **Browser test data:** Playwright needs real accounts. Proposal: a dedicated throwaway
  database `umucyo_f1_browser_test` loaded from the schema dump, with test users created by
  the test script itself (no change to `umucyo_dev` or any real data). Deleted after use only
  with your approval.
- Full Laravel and legacy suites; `npm run build` sizes.

## 7. Out of scope

POS and all module screens (F2+), the SUPER_ADMIN console (F6), offline/service worker (F7),
any API or schema change, new packages.

## 8. Decisions for you

1. Approve F1 as described.
2. Navigation for unbuilt modules: **disabled "Soon" items (recommended)** or hidden.
3. Browser tests on a throwaway `umucyo_f1_browser_test` database (recommended).
4. Separately: the pre-existing B9 parity date drift (F0 report §6.1) – fix now or later.
