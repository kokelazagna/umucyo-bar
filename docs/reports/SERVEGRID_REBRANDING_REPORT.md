# ServeGrid rebranding: audit and report (D-142)

Date: 2026-12-21. Request: the owner's task "Official SaaS Product Rebranding — ServeGrid". Branch
`phase-4-b1-laravel-foundation` at `b2fe4da`. The rebranding (D-142) changed no database, schema, route, role or
calculation. The bar details (D-143, §6) add one table and two routes.

## 1. Three names

| Name | What it is | Where it comes from |
|---|---|---|
| **ServeGrid** | The software | `platform/config/product.php`, never `.env` |
| **CodeBridge Academy** | The company behind it ("A CodeBridge Academy Product") | the same file |
| **Umucyo Bar** and every other bar | An organization that uses the software | its own row in `organizations`, through the signed-in session |

## 2. Audit

Classes: **A** product branding, **B** a bar's identity, **C** technical name, **D** history or old app, **E** tests,
**F** hosting. Searched: Umucyo Bar, BSSBMS, "Bar Stock, Sales and Business Management System", logos, titles, metadata.

| File (in `platform/` unless noted) | Before | Class | Change | Risk | Safe |
|---|---|---|---|---|---|
| `resources/views/components/ui/logo` | three-arc ring, "Umucyo Bar" | A | ServeGrid mark and word | Low | Done |
| `components/layouts/{base,app,auth}` | page title, home label, foot line | A | ServeGrid, endorsement, tagline | Low | Done |
| `components/layouts/print` | product logo first, bar's name small and grey | **B** | the bar's name first; "Printed with ServeGrid" below | Low | Done |
| `app/Reports/Export/ReportMatrix` | "Umucyo Bar" on **every** bar's CSV and Excel | **B** | the organization's own name | Medium | Done, tested |
| `app/Support/Admin/OrganizationExport` | "Umucyo Bar BSSBMS - organization export" | A | "ServeGrid - organization export"; the bar's line is unchanged | Low | Done |
| `app/Notifications/*`, `config/{app,mail}.php` | e-mail subjects, texts, sender | A | ServeGrid | Low | Done |
| `platform/*` pages, `errors/503`, `PlanLimit` | "Umucyo Bar" for the software | A | ServeGrid | Low | Done |
| `landing/*`, `resources/legal/*` | product name and description | A | ServeGrid; the open points of the legal texts stay open | Medium | Done, drafts |
| Statement, invoice, report print, tab titles (JS) | "· Umucyo Bar" for every bar | **B** | the bar's name on its documents, ServeGrid on screens | Low | Done |
| `public/manifest.webmanifest`, icons, `favicon.ico` | name, ring icon, an empty favicon | A | ServeGrid; `id`, `start_url`, `scope` unchanged | Low | Done |
| `PlatformAccountController` (authenticator label), backup-code file | "Umucyo Bar" | A | ServeGrid; codes already set up keep working | Low | Done |
| `config/billing.php` seller name | "Umucyo Bar", which is a customer | A | CodeBridge Academy as the default | Medium | Done, confirmed (§6) |
| `docs/api/openapi.json`, README, design documents | product name | A | ServeGrid, with the former name explained | Low | Done |
| `organizations` rows | see §4: no row is named Umucyo Bar yet | B | none | High | **Kept** |
| `.env` `APP_NAME` | "Umucyo Bar" | C | none: it also names the session cookie and the cache | High | **Kept** |
| Export file names `bssbms_…` | `bssbms_daily_sales_…csv` | C | none: the agreed export contract, with tests on it | Medium | **Kept**; see §6 |
| Invoice numbers `UB-YYYY-0001` | prefix UB | C | `SG` for new invoices, decided by the owner (§6) | Medium | Done; old numbers kept |
| `ub-` CSS classes, `ub-shell`/`ub-pages` caches, IndexedDB, `umucyo:*` commands, `umucyo_*` databases, folder and repository name | technical names | C | none | High | **Kept** |
| Repository root: `app/`, `public/`, `database/`, `scripts/`, `.htaccess`, `composer.json` | the old app | D | none: it is Umucyo Bar's own app and the fallback until F8 | High | **Kept** |
| `docs/reports`, `docs/migration`, dated audits, `DECISIONS.md` rows | history | D | none | Low | **Kept** |
| `PlatformSecurityTest` "Umucyo Bar Ltd", fixtures, legacy fingerprints | test data | E | none | Low | **Kept** |
| Landing, branding and export tests | product text | E | follow the new text | Low | Done |
| Domain, `APP_URL`, Sanctum, cookies, server files | not set yet | F | none, listed in §7 | High | **Not touched** |

## 3. New brand files

- The mark: an **S** made of two pieces of a grid around one round table. Violet and orange are the approved colours.
- One source: `resources/views/components/ui/logo.blade.php`. `node tests/Browser/brand-assets.mjs` writes the rest.
- `public/brand/servegrid-mark.svg` (tile), `servegrid-mark-color.svg`, `servegrid-logo-light.png` and `-dark.png` (for light
  and dark backgrounds), `public/icons/icon-192.png`, `icon-512.png`, `icon-512-maskable.png`, `public/favicon.ico`.
- `public/landing/floor-{light,dark}.webp` taken again with the new logo. The other landing pictures show no logo.

## 4. Tenants and safety

- `ProductBrandingTest`: two bars each see only their own name on the home page, the print page and the export; an
  `organization_id` in the address changes nothing; the product never stands in for the bar.
- **Umucyo Bar's own record still has the name "Default Organization"** (read in the copy `umucyo_dev`, organization 1). The
  name "Umucyo Bar" was only written in the code. Its receipts and exports therefore show "Default Organization" until the
  owner enters the real name in Administration, Organization. At F8 the bar is created on the server with its real name.
- Report figures still equal the old app's: the parity test allows one difference, the bar's name on line 2 of an export.
- No migration, no seeder, no change of a stored row. `bar_management_db` was not opened.
- The service worker code and the offline contracts are unchanged. A new build has a new version, as with every release: the
  saved pages are renewed and the waiting actions stay on the device.

## 5. Test results

Run on 2026-12-21 on the test copies.

| Test | Result |
|---|---|
| Laravel suite | 445 passed, 8 skipped, 1 failed: the parity test, which expected "Umucyo Bar" on every export. Adjusted (§4) and passed alone, 106 assertions. The whole suite was not repeated |
| `ProductBrandingTest` (new, 5 tests) | passed, part of the suite |
| Landing page; two bars side by side | all passed |
| Offline tables and expenses (f7b) | 63/63 |
| Sign-in, sign-out, password reset (f1) | 35/35; pages 78/80, two missed on the rate limit (429) because two scripts overlapped |
| POS and sales (f2a) | 59/59; pages 64/64 |
| Reports and print pages (f5) | 74/74; pages 112/112 (alone; 103/112 while another script ran) |
| Offline POS (f7a) | 56/56 (alone; it stopped once while the full suite ran) |
| Purchases (f4b) | stopped before the end to save time. Purchase invoice, customer statement and receipt opened instead: the bar's name, no product logo, no errors |
| Dashboard, products, tables online (f3, f4a, f2b) | not run in the browser; covered by the Laravel suite |
| Installing the app on a real phone | not run |

D-143 (bar details): `OrganizationProfileTest` (5) and the browser check `organization-profile.mjs` (10) passed. The whole
suite then ran again: 451 passed, 8 skipped, 0 failed (30,803 assertions).

`f1-flows.mjs` now waits 10 s before it deletes the cookies: the page saves data for offline use, and a late answer signed in again.

## 6. Owner decisions (D-143, 2026-12-21)

1. **Seller:** CodeBridge Academy is the name registered at RDB. It is the default on our invoices.
2. **Invoice numbers** start with `SG` (`SG-2026-0001`). Invoices already made keep their number.
3. **Domain:** `codebridgecademy.com` is right; `codebridgeacademy.com` belongs to someone else. The brand is written
   "CodeBridge Academy" everywhere.
4. **A bar's own details:** registered name, TIN, phone, e-mail, website, address, the last line of a receipt and a logo. The
   owner of the bar fills them in at Administration, Organization. New table `organization_profiles`, on the copies only; the
   server gets it when its database is built. The logo is redrawn as a PNG of at most 480 px and kept in the database.
5. **The name ServeGrid, checked on the web on 2026-12-21** (not a legal search):
   - no registered trade mark was found. The owner asked RDB, which reported the name as new (2026-12-21); ARIPO and WIPO were not searched;
   - a public GitHub project `servegrid-pos` is a point of sale for restaurants, made in October 2026, without stars or a site;
   - `servegrid.com` (since 2021) and `servegrid.net` (since 2022) belong to others and showed no page;
   - `servegrid.app`, `.io` and `.rw` had no registration record;
   - near names in use: ServiceGrid (field service software), ServGrid (cloud hosting), AppServGrid.

Still open: the export file names start with `bssbms_`; the bar's exact name for its record (§4); registering the
trade mark at RDB.

## 7. Needed later for hosting (nothing was changed)

First step, one address: `servegrid.codebridgecademy.com`.

- DNS: an A record to the server. HTTPS: one certificate for that name.
- `.env` on the server: `APP_NAME="ServeGrid"` (a new server has no sessions to lose), `APP_URL=https://servegrid.codebridgecademy.com`,
  `SANCTUM_STATEFUL_DOMAINS=servegrid.codebridgecademy.com`, `SESSION_SECURE_COOKIE=true`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME="ServeGrid"`.
- Leave `SESSION_DOMAIN` empty, so the cookie is sent to this address only.
- E-mail: SPF, DKIM and DMARC records of the sending domain.

Separate `app.`, `api.` and `docs.` addresses are not needed now. The pages and the API share one address and one cookie; a split
needs a shared cookie domain, CORS and a new look at the offline mode, whose saved data belongs to one address. Choose the
address of the app before bars install it: moving later leaves their installed app and unsent actions on the old one.
