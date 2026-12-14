# F6b – Platform console (2026-12-10)

Status: **accepted by the owner 2026-12-13 (D-100)**, with the review fixes D-099. Committed `bf1e0cb`, pushed (D-101).

First labelled F7; renamed F6b on 2026-12-13 (D-099), because in the approved F0–F8 roadmap F7 is the
offline PWA on the new frontend and the SUPER_ADMIN console belongs to F6 (`F0_F8_FRONTEND_ASSESSMENT.md` §8).

## 1. Scope

The owner asked for a table of "the organizations that trusted us" on the Organization page, and
for live search and filters on every table. A list of every organization is **platform data**: a
tenant owner must never read another organization (CLAUDE.md §7). The owner therefore chose the
**platform console** — a SUPER_ADMIN area on the dedicated `platform` guard (P-017), never the
tenant session.

This phase adds pages only. No API, schema, ability or business rule changed: the console is a frame
over the accepted B11 platform API (`/api/v1/platform/*`).

## 2. Routes and access

| Route | Page | Guard |
|---|---|---|
| `/platform/login` | `platform/login` | none; a signed-in platform admin is sent to the organizations page |
| `/platform/organizations` | `platform/organizations/index` | `auth:platform` + `platform.active` |
| `/platform/organizations/{id}` | `platform/organizations/show` | `auth:platform` + `platform.active` |

- A guest (or a tenant member) opening a `/platform/*` page is redirected to `/platform/login`
  (`bootstrap/app.php`, `redirectGuestsTo`); the tenant sign-in page is never used for it.
- The layout (`components/layouts/platform`) shows no tenant navigation, no organization switcher
  and no tenant user menu. It carries the platform badge, the administrator's name and sign out
  (`POST platform/auth/logout`).
- A disabled platform admin is refused by `platform.active` (403), as on the API.

## 3. Pages

**Organizations (`/platform/organizations`)**
- Live search on name and short name, status filter (all / active / suspended), rows per page and
  paging, from `GET platform/organizations`. Search and status run in the page (local mode of
  `lib/list-page.js`) because the platform API pages but does not search.
- Columns: organization (name, short name), status, active members, created, actions.
- View opens the organization page; suspend / activate asks for confirmation first
  (`POST platform/organizations/{id}/suspend|activate`, audited on the platform side). Nothing is
  deleted: suspending only stops sign-in.

**Organization (`/platform/organizations/{id}`)**
- Status, short name, created, active members and the organization's owners, from
  `GET platform/organizations/{id}`; suspend / activate in the header.
- An unknown id is a 404 page (the server resolves the organization for the title only).

## 4. Sub-navigation removed

The Users, Audit log, Organization and Data export tabs are gone from every Administration page
(owner request, same day). `admin/partials/subnav.blade.php` is deleted; the sidebar's
Administration group is the only navigation between those four pages.

## 5. Table survey (live search and filters)

Every list table already had the shared live filter bar (`lib/list-page.js`): products, categories,
suppliers (+ supplier page purchases), inventory stock, movements and adjustments, purchases, cash
session history, expenses, customers, sales, users, audit log, and the new organizations table.
Filters reload while typing or on change, and live in the URL.

Added later the same day (2026-12-10), and recorded on 2026-12-13 (D-099):
- **Free-text `q` on three read APIs** (an API addition, like D-084): `GET audit-logs` (details,
  action, record type, IP, user name or username), `GET cash/sessions/{id}` (its movements:
  description, kind, reference type, who recorded them) and `GET stock/movements` (product name or
  code, reason, reference type). The search only narrows the rows the organization may already read.
  Tests: `tests/Feature/Security/FreeTextSearchTest.php` (3 tests, cross-tenant included, D-099).
- **In-page search** of the item and payment tables on the sale page and the item table on the
  purchase page (`lib/table-search.js`, no request). It was not connected to the page scripts at
  first; fixed in the review (D-099).

Not searched: a customer's debts and payments, an organization's owners and the report tables (fixed
by the period bar).

## 6. Verification (2026-12-10)

| Check | Result |
|---|---|
| `php artisan test tests/Feature/Frontend/F6bPlatformConsoleTest.php` | **6 passed, 33 assertions** |
| `php artisan test tests/Feature/Frontend` | **106 passed, 1450 assertions** |
| `vendor/bin/pint --test` (PHP 8.4) | **pass, 365 files** |
| `npm run build` | pass, `platform.js` chunk built |
| Browser (1440 and 390 px, throwaway `umucyo_laravel_test` copy) | **pass**: sign-in → list (13 organizations), live search 13 → 1, status filter, suspend → `Suspended` → activate → `Active`, sign out → `/platform/login`; organization page renders facts and owners |
| Console errors / document overflow | 0 / 0 at 1440 and 390 |

A layout bug found in the browser check was fixed: the platform shell did not forward the page's
`@vite` head slot, so `platform.js` never loaded. After the fix the flows above pass. The apex
(320–1920 px) matrix and an axe run were not repeated for these pages; the list fits 390 px after
hiding the Members column below 480 px.

## 7. State

All F6b work is **uncommitted** on `phase-4-b1-laravel-foundation`, together with the uncommitted F6
administration pages.
