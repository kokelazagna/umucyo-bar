# F6 – Administration: users, audit log, organization and data export (built 2026-12-10)

Status: **built 2026-12-10, accepted by the owner 2026-12-13 (D-100), committed `bf1e0cb`, pushed (D-101).**

**Review 2026-12-13 (D-099):** 8 findings fixed: the users role filter (it showed an empty list for
every role), the dead "View" row action, the unconnected sale/purchase table search, the export
download (now fetched with the session, so a refusal is a message), tests and approval for the `q`
search the audit log, cash session and stock movement APIs gained the same day, the console session
dialog, red Suspend/Deactivate confirmations, and the records (the console is now F6b).

**No schema, ability, business-rule or package change.** One API addition, approved afterwards
(D-099): the free-text `q` search on `GET audit-logs`, `GET cash/sessions/{id}` and `GET stock/movements`. Every page is a frame over the
accepted B11 administration API; every read and write is authorized again on the server. The
pages compute no figure of their own and store nothing. They are online only.

## 1. Navigation

The four "Soon" items of the Administration group are now links, so no disabled "Soon" item
remains in the shell:

| Item | Page |
|---|---|
| Users | `/admin/users`, `/admin/users/new`, `/admin/users/{id}` |
| Audit log | `/admin/audit-log` |
| Organization | `/admin/organization` |
| Data export | `/admin/export` |

`config/navigation.php` names the routes (`web.admin.users.*`, `web.admin.audit`,
`web.admin.organization`, `web.admin.export`). All four remain **owner only**, through the
abilities they already had: `users.manage`, `audit.view`, `organization.manage`,
`organization.export`.

The four pages have no sub-navigation between them (owner request, 2026-12-10); the sidebar's
Administration group is the only navigation, and `admin/partials/subnav.blade.php` was deleted.

## 2. Pages

**Users list (`/admin/users`)**
- Search (name, username, e-mail, phone), role and status filters; rows per page and paging.
- The list is loaded once (100 per request) and searched in the page, because the users API has
  no text search (`lib/list-page.js`, local mode, the same pattern as suppliers).
- Columns: member (name, `@username`, "you" on your own row), role, contact, last sign-in,
  status.
- Each row: edit and deactivate/activate. Your own row has **no toggle**, because the server
  refuses changing your own status.
- Deactivate/activate asks for confirmation in a dialog; on success the dialog closes, a toast
  names the member and the list reloads. Records are never deleted.

**User form (`/admin/users/new`, `/admin/users/{id}`)**
- Details (full name, username, e-mail, phone), role, status and password, saved with
  `POST users` or `PUT users/{id}`; a new user opens on their page.
- Roles come from `GET roles`. Server messages appear on their fields (the legacy rules:
  username format, unique username and e-mail, password letter + digit, last active owner).
- Your own account: role and status are disabled and the page says why.
- A member whose account belongs to another organization (`home: false`): name, username,
  e-mail and phone are read only and the password card is hidden; only the role and status in
  this organization are editable. The server refuses account changes with 403, so the page does
  not offer them.
- Loading, load error with "Try again", and the status badge in the header.

**Audit log (`/admin/audit-log`)**
- Filters: action (from `GET audit-logs/actions`), user (from `GET users`), From and To dates;
  all server side (`GET audit-logs`, 50 a page), and the filters live in the URL.
- Columns: time, user (`@username` below), action (shown exactly as stored), record
  (`entity_type #id`), details, IP address. Long details wrap instead of stretching the table.
- Only the organization's rows: the API's tenant scope never returns platform rows
  (`organization_id NULL`).

**Organization (`/admin/organization`)**
- Name form (`GET`/`PUT organization`, audited by the server), 2 to 150 characters.
- Details read only: slug, status, created, members.
- Plan and usage read only from `GET organization/subscription`: plan name and code, status,
  user and location limits, active users, trial/period end. With no subscription row the card
  says so; it never invents a plan or a price.
- Suspension is explained as a platform-administrator action.

**Data export (`/admin/export`)**
- One button downloads `GET organization/export`: a ZIP with a README and one CSV per table,
  only this organization's rows, passwords and tokens never included.
- The file list is the export's own table list (`OrganizationExport::tables()`), read on the
  server, so it cannot drift from what the file contains.
- The page says the export is logged and that full backup and restore are platform operations.

## 3. Design and implementation notes

- Same shell, page header, cards, tables, dialogs, badges, list helper and form conventions as
  F4/F5 (`lib/list-page.js`, `ui/api-form.js`). One page script, `resources/js/pages/admin.js`,
  added to the Vite inputs.
- Small CSS additions only: the audit details column wraps; the export file list is two
  columns on wide screens and one below 768 px; the four administration tabs wrap below 480 px
  instead of being clipped (they were cut off at 390 px in review).
- The users and audit endpoints are already covered by the B11 tests; this phase adds page-
  level tests only (routing, abilities, markup the scripts use).

## 4. Verification (real results, 2026-12-10)

| Check | Result |
|---|---|
| `php artisan test --filter=F6AdminPagesTest` | **6 passed, 80 assertions** |
| `php artisan test --filter=F1ShellAuthTest` (after the navigation change) | **12 passed, 121 assertions** |
| Browser review, 6 pages (users, new user, one member page, audit, organization, export), 1440 light and dark | **axe 0 serious/critical violations** (tags wcag2a, wcag2aa, wcag21aa, wcag22aa), **no console or page errors** |
| Browser review at 390 px (light) and screenshot review | passed; the tab row clipping found there was fixed and re-checked |
| Overflow matrix: 5 pages × 320, 375, 390, 768, 1024, 1280, 1440, 1920 px, run twice | **no document overflow, no console or page errors** |
| Flow check in a real browser | create user → page; refused form shows 3 field errors; edit saved; deactivate then activate (dialog closes, badge flips); audit action filter (50 entries, all `login`); organization name saved; export downloaded a 50,112-byte ZIP named `bssbms_export_f1-akagera_20261210_120734.zip` |
| `npm run build` | passed; `admin` chunk built |

All browser work ran against the throwaway `umucyo_f1_browser_test` database, never
`umucyo_dev` or the real database. The review and flow scripts were temporary and are not
committed; no screenshots were committed.

## 5. Known limits and open items

- **Accepted 2026-12-13 (D-100)** after the review fixes (D-099); not committed.
- No committed browser suite or screenshots for F6 (F1–F5 each have one). A dedicated
  `f6-admin.mjs` can be added if the owner wants the same review evidence as earlier phases.
- The "Plan and usage" populated branch was checked in code and by the B13 API tests, but not
  in the browser: the browser test organization has no subscription row.
- This phase builds only the four Administration navigation items. Floor setup (areas and
  tables), expense-category management and the SUPER_ADMIN console were mentioned for F6 in
  earlier reports but are not in this navigation and are **not built**.
- Local browser runs create members in the throwaway database; as everywhere else, records are
  deactivated, never deleted.
