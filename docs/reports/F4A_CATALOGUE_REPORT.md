# F4a – Products, categories and suppliers: build report

**Date:** 2026-12-08 · **Branch:** `phase-4-b1-laravel-foundation` · **Status:** built (D-080),
**accepted by the owner (D-081)**. Committed with F4b in `d6afd89` (D-087), pushed (D-092).
**Approved scope:** `F4_OPERATIONS_PROPOSAL.md` (D-078), approved as recommended (D-079). F4a is
the first of three deliveries (F4a catalogue, F4b inventory and purchases, F4c money).
**Owner requests during the build (2026-12-08):** pagination with rows per page on every list,
bulk delete, and two fields per row on the new-product form. See §2 for how each was handled.

## 1. What was built

| Screen | Result |
|---|---|
| **Products** `/products` | Search (name, brand, barcode or code), category, status and a "Low stock only" switch. Table: product with its code and brand, category, stock in the base unit with a Low / Out of stock badge, selling and purchase price, selling units, status. Filters, page and rows per page are kept in the URL. Header actions: **Categories**, **New product** |
| **New product** `/products/new` and **product page** `/products/{id}` | Cards: Details; Prices and stock (stock, weighted average cost and code are shown, not edited); Selling units (pack/crate rows with "base units in it" and an optional price; an empty price means selling price × units, as the API does). Field errors come from the server and land on their fields; unit errors under the units. A new product opens on its own page. Leaving with unsaved changes asks first. Status badge with **Deactivate / Activate** and a confirmation |
| Conversion and history (product page, `settings.manage` only: manager, owner) | **Change a conversion** dialog (unit, base units in it, price, reason) through `PUT product-units/{id}/conversion`; the history below lists each change with before → after, date, person and reason. The base unit's factor is fixed at 1. A stock manager sees neither, and the API refuses them (403) |
| **Categories** `/products/categories` | Status filter, add and edit in one dialog, deactivate / activate with a confirmation that says what happens, product count per category |
| **Suppliers** `/suppliers` | Status filter; purchases, total bought and still owed per supplier; **New supplier** dialog that opens the new supplier's page |
| **Supplier page** `/suppliers/{id}` | Totals (purchases, bought, paid, still owed; cancelled purchases are not counted), editable details, deactivate / activate, purchase list with status in words and its own pager |
| Navigation | Products and Suppliers are live (no longer "Soon") for `catalog.manage` roles (owner, manager, stock manager); sub-pages mark their item current. A cashier gets the 403 page |

**No API route, controller rule, schema, migration, ability or business rule changed.** Every
figure is shown as the API answers it.

## 2. Owner requests during the build

| Request | What was done |
|---|---|
| "Pagination on the pages with tables, choose the number of rows per page" | Every list (products, categories, suppliers, a supplier's purchases) has Previous / Next, "Page x of y · n items" and a **Rows per page** field with 10, 25 (default), 50 and 100. The choice is kept in the URL (`per_page`) and starts again from page 1. The pager appears as soon as there are more than 10 rows |
| "Bulk delete" | **Not built as delete.** Records are never deleted (CLAUDE.md §9: cancelled or deactivated, never deleted), and the API has no delete endpoint for products, categories or suppliers. Instead each list has **bulk deactivate / activate**: a select box per row and "select all on this page", a bar with the count, and a confirmation that names how many records change and says nothing is deleted. Records already in the target status are left as they are. Each record goes through its own existing toggle endpoint (with its audit entry), one after the other, at most 25 per action (the API allows 60 requests a minute per user, F2b-1). A real delete would be a backend and business-rule change (what happens to sales, purchases and stock history that point to the record) and needs a separate owner decision |
| "Search must be live everywhere search is located" (after acceptance) | Every search field now updates while typing. **Products** (name, brand, barcode or code) and the **sales history** (receipt number, F2a) reload about 0.35 s after the last key stroke; Enter reloads at once; selects, switches and dates reload on change. The Apply buttons are gone, Reset stays. The POS product search and the customer search at payment were already live. Suppliers and categories have no search field because their API has no text search (adding one is a backend change) |
| "Pagination to all tables" (after acceptance) | The **sales history** now uses the shared list helper too: rows per page (10/25/50/100) in the URL, the same pager as the other lists. Every list table therefore has pagination and rows per page. Not paginated on purpose: the lines and payments of one sale and its receipt (bounded by that sale), and the dashboard's "Recent sales" preview (a fixed short list with "View all", which opens the paginated history) |
| "Add Code and Barcode columns to the products table" (after acceptance) | Two columns, **Code** and **Barcode** ("–" when a product has none). On phones (below 480 px) they give way and the code and barcode show under the product name instead. To keep them visible beside the sidebar at 1024 px, Category (also a filter) gives way below 1280 px and the products and sales tables use tighter cells there (`ub-table--dense`) |
| "Still no pagination and other tables do not have filters except products" (after acceptance) | **Pager always shown** whenever a list has rows ("Page 1 of 1 · 9 products", Previous/Next disabled at the ends); before, it hid itself at 10 rows or fewer. **Filters on every list:** categories (search name/description + status), suppliers (search name, business, phone, e-mail + status), a supplier's purchases (reference, status, from/to date). Their API has no text search, so these lists use the helper's **local mode**: all rows are loaded once (100 a request, at most 1,000), then search, filters and paging run in the page, so typing costs no request. **Filter toolbar redesigned:** one panel, fields side by side and bottom-aligned, search widest, Reset at the end (it wrapped onto a line of its own before). An empty table no longer shows a stray scrollbar (the hidden caption sat below it) |
| "Rows per page must be on top of the table and only that input with numbers" (after acceptance) | Rows per page is a plain number field (10, 25, 50, 100) at the end of each list's filter toolbar, above the table; no visible label (screen readers still hear "Rows per page"). Reset also brings it back to 25. Under the table only Previous, the page count and Next remain |
| "Two inputs on one row on the new product form" | From 768 px the product form shows two fields per row: Name / Category, Brand / Barcode, Base unit / Status, Purchase price / Selling price, Minimum stock / Expiry date. The supplier fields (dialog and supplier page) follow the same rule. Below 768 px it stays one column so phone fields keep their width |

## 3. Files

New:
- `resources/views/products/{index,form,categories}.blade.php`
- `resources/views/suppliers/{index,show}.blade.php`, `suppliers/partials/fields.blade.php`
- `resources/views/partials/{list-states,list-pager,list-bulk}.blade.php`
- `resources/js/lib/list-page.js`: shared list helper (filters in the URL, states, pager, rows per page, bulk)
- `resources/js/pages/{products,suppliers}.js`
- `tests/Feature/Frontend/F4aCatalogueTest.php`, `tests/Browser/f4a-catalogue.mjs`

Changed:
- `routes/web.php`: the `web.products.*` and `web.suppliers.*` pages under `can:catalog.manage`
- `config/navigation.php`: Products and Suppliers point to the built pages
- `AppServiceProvider`: the shell composer covers `products.*` and `suppliers.*`
- `vite.config.js`: the two page entries
- `resources/css/components.css`: table cells (`ub-cell-main`, `ub-cell-sub`, `ub-table__actions`, `ub-hide-medium`), unit rows, the select column, the bulk bar and the pager with rows per page
- `resources/js/lib/dom.js`: `clearFieldErrors` hides a static error line (`data-static`) instead of removing it (bug found by the browser test: after a first refused save, a second unit error had nowhere to show)
- `resources/views/components/ui/table.blade.php`: `list-body` and `body` options name the table's own `tbody`. Before, list pages put a second `tbody` inside it (the dashboard's recent sales and the supplier purchases too, F3/F4a), which left an empty `tbody` in the page
- `resources/views/sales/index.blade.php`, `resources/js/pages/sales.js` (F2a): the sales history uses the list helper (live receipt search, rows per page); the seller column gives way below 1280 px
- `resources/views/dashboard/index.blade.php`: recent sales use the table's own `tbody`
- `tests/Browser/f2a-pos-sales.mjs`: the receipt search no longer clicks Apply
- `tests/Feature/Frontend/F1ShellAuthTest.php`, `tests/Browser/f1-flows.mjs`: Products and Suppliers are now built, so 10 items remain "Soon"
- Docs: `docs/design/SCREEN_INVENTORY.md`, `docs/design/FRONTEND_CONVENTIONS.md`, `DECISIONS.md` (D-080), `PROJECT_STATUS.md`, `CLAUDE.md`

## 4. Tests (real results, 2026-12-08)

| Suite | Result |
|---|---|
| `tests/Feature/Frontend/F4aCatalogueTest.php` | **9 passed**: pages per role (cashier 403, guests redirected); conversion part only for `settings.manage`; the new-product page has no toggle or history; another organization's product or supplier is 404 (cross-tenant); navigation current state; rows per page and bulk deactivate/activate present, no delete control; two fields per row; nonce CSP and no inline code |
| Frontend folder (F0–F4a) | **68 passed** (741 assertions) |
| Full Laravel suite | **302 passed, 7 skipped, 1 failed**; the failure is the pre-existing B9 parity date drift (`ReportsDashboardParityTest`), not caused by F4a |
| Pint | passed |
| Browser `f4a-catalogue.mjs` (throwaway `umucyo_f1_browser_test`) | **59/59** flow and keyboard checks; **96/96** matrix (6 pages × 8 widths × 2 themes: axe WCAG 2.2 AA with no serious/critical findings, no horizontal overflow, no console or CSP errors) |
| Browser regression | see §4.1 |
| Legacy (PHP 8.2, `umucyo_live1011_test`) | Lint and path checks OK; cross-tenant 42/0; reference 92/0; login 15/0; acceptance 31/0; render OK. The fingerprint file was saved and restored (byte-identical) |

Browser flows (real API): list rows equal the API; search, low stock and category filters equal
the API and stay in the URL; a refused new product marks the server's field errors and saves
nothing; a new product with a crate of 20 and no price gets 20 × the selling price; edit adds a
pack and removing it deletes only the pack; a duplicate unit is refused (422) with the server's
message under the units; a manager's conversion change is saved with its reason and shown in the
history; deactivate and activate reach the server; categories add, edit and deactivate; a
supplier with a refused phone is marked on the field, then added, edited and deactivated; the
stock manager may edit a product but has no conversion part and the API refuses them; the
cashier gets 403. **Bulk:** ticking a row shows the bar and count; deactivating an already
inactive supplier is refused in the dialog; activate and deactivate reach the server and reload
the list; select all and clear work, and focus returns to "select all". **Rows per page:**
`?per_page=10` is used and the pager shows only above 10 rows. The switch to 50 rows was **not
exercised** in this run because the throwaway database has 10 or fewer suppliers (the test runs
it automatically when there are more). **Keyboard:** visible focus on the product form, Tab
order, Enter on "Add a selling unit", the category dialog opens and closes with Escape.

Screenshots of the six pages (products, new product, product, categories, suppliers, supplier)
at 390 / 768 / 1024 / 1440 px in both themes, plus the keyboard check: `docs/reports/f4a-screens/`.
Captured 2026-12-10 with `node tests/Browser/f4a-catalogue.mjs http://127.0.0.1:8001 <dir>`
against the throwaway `umucyo_f1_browser_test`: 72/72 flow and keyboard checks, 96/96 matrix.

### 4.1 Remaining suite results

(filled in below once the runs finish)

## 5. Quality gates

| # | Gate | Result |
|---|---|---|
| 1 | Professional SaaS look | pass – screenshots |
| 2 | Visual hierarchy | pass – filters, table, pager; on the product page details, prices, units, then history |
| 3 | Design-system consistency | pass – tokens, `x-ui` components, shared list partials |
| 4 | Desktop, tablet, mobile | pass – 96/96 matrix; lower-priority columns give way below 1280 px and 480 px |
| 5 | States | pass – loading skeleton, empty, no results, error with retry, refused input, confirmation, success toasts, 403/404 |
| 6 | Understandable | pass – unit rows say "base units in it", empty prices explained, deactivation says what stays |
| 7 | Permissions | pass – pages per ability, conversion only for `settings.manage`, tested in page and API |
| 8 | Accessibility | pass – axe, keyboard, labelled select boxes ("Select Primus 72cl"), statuses in words |
| 9 | Existing behaviour | pass – no API change; suites in §4 |
| 10 | Performance | pass – one request per list load; bulk is sequential and capped |
| 11 | Offline | as approved – online only until F7 |
| 12 | Real browser review | pass – built-in browser and the matrix |

## 6. Open items for the owner

1. Commit F4a on request (the fingerprint file and `SyncApiTest.php` stay out).
2. **Bulk delete** is replaced by bulk deactivate / activate (§2). If a real delete is wanted, it
   is a backend and business-rule decision: which records may be deleted (e.g. only those never
   used in a sale, purchase or stock movement) and what is kept for the audit trail.
3. Still open: API limit F2b-1 (60 a minute per user, which also caps bulk actions at 25), the B9
   parity date drift, deleting the throwaway databases.
4. Next: F4b (inventory and purchases), then F4c.

## 7. Testing links

- `http://localhost:8001/products` – the throwaway database. Accounts `f1_owner`, `f1_manager`
  (conversion and history), `f1_stock` (no conversion), `f1_cashier` (403). The test password is
  in `platform/tests/Browser/f1-seed.php`.
- `http://localhost:8000/products` – `umucyo_dev`, with your own development account.
