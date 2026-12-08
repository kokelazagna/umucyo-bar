# F2b – Tables and tabs: build report

**Date:** 2026-12-08 · **Branch:** `phase-4-b1-laravel-foundation` · **Status:** built (D-072),
**accepted by the owner (D-073)**. Not committed.
**Approved scope:** `F2_POS_TABLES_SALES_PROPOSAL.md` (D-067), approved as recommended (D-068),
part **F2b**. F2a (POS and sales) is accepted (D-070) and pushed (`a643661`).

## 1. What was built

| Area | Result |
|---|---|
| Floor `/tables` (`tables.serve`: owner, manager, cashier) | Every table by area, from `GET tables`. Each tile states its condition in words: **Free** (seats), **Open tab** (amount due, since when, waiter) or **Round to serve** (drafted rounds not served yet). Inactive tables show **Out of service** and cannot be opened. Area chips and an "Open tabs only" switch, both kept in the URL. A summary line gives open tabs, amount due and free tables. The floor refreshes every 30 s while visible, because other staff open and settle tabs too. Tables are sorted by code (T-2 before T-10) |
| Open a tab | Tapping a free table opens a dialog with an optional waiter (active staff), then `POST table-sessions` and the tab page. If someone opened the table in the meantime, the server's message is shown and the floor reloads |
| Tab `/tables/tabs/{id}` | The POS product picker (same catalogue, search, barcode and unit picker) beside the tab panel. **New round:** each tap adds to a draft round on the server; tapping a product already in the round adds one to its line. +/−, quantity input, remove and clear. Nothing is billed and no stock is taken until **Serve round**, which bills the round and takes stock once. **Bill:** the served lines with quantity × price, the receipt number and the rounds served |
| Payment | The POS payment panel: cash, Mobile Money, card, bank, split, references. The first row follows the amount due. Payments may be **partial**: the tab stays open with the rest due. Following D-071, a debtor is asked for only while part stays unpaid. Choosing one puts the rest on that customer's account and closes the tab. The button says what will happen: "Settle 1,900 RWF", "Record payment 500 RWF", "Pay 500 RWF, rest on credit" or "Put 600 RWF on credit". The settlement keeps one `client_id` across retries of the same payment (P-033); a 409 answer reloads the tab and never pays twice. The dialog shows receipt, total, paid, credit and what is still due, with **Print receipt** |
| Manager discount | Manager only (`sales.discount`). It is sent only when typed, so the stored discount stays otherwise (backend U9). "Due now" shows a preview |
| Close empty tab | Offered when nothing was served, or when every line was voided and nothing paid (the backend rule). The table becomes free |
| Manager actions (`tables.manage`) | **Void** a served line (reason ≥ 3 characters; its stock goes back). **Move to table** (free tables only, reason). **Merge a tab** (another open tab into this one, reason). Each is a confirmation dialog posting to the B8 endpoint, and the tab is re-rendered from the answer. Cashiers see none of them |
| Cash session | Same badge, alert and "Open cash session" dialog as the POS. The backend needs a session only for cash payments, so the alert says a non-cash payment is possible |
| States | Loading skeletons, empty floor (setup is F6), no open tabs, load error with retry, closed tab (read only, link back to the floor and to the sale), offline (writes paused), server refusals as messages, success toasts |
| Navigation | "Tables and tabs" is now a live link, marked current on the floor and on every tab. The home page shows it as Ready |

**Shared code (refactor of F2a, no behaviour change):**
- The catalogue, payment panel and cash-session parts of the POS moved into `resources/js/lib/{catalogue,payment-panel,cash-session}.js` and the Blade partials `pos/partials/{catalogue,payment,templates,cash-session}`. The POS and the tab use the same code.
- The F2a browser run (60/60, 64/64) passed after the move.

**No API route, controller rule, schema, migration or business rule changed.** Drafts, serving, stock, payments, credit, voids, transfers and merges are the accepted B8 actions.

## 2. Files

New:
- Views: `tables/index`, `tables/tab`, `pos/partials/{catalogue,payment,templates,cash-session}`.
- JavaScript: `resources/js/pages/tables.js`, `resources/js/lib/{catalogue,payment-panel,cash-session}.js`.
- Tests: `tests/Feature/Frontend/F2bTablesTest.php`, `tests/Browser/f2b-tables.mjs`.
- Screenshots: `docs/reports/f2b-screens/`.

Changed:
- `routes/web.php` (`web.tables.index`, `web.tables.tab`) and `config/navigation.php` (Tables link).
- `AppServiceProvider` (shell composer for `tables.*`).
- `pos/index.blade.php` and `pages/pos.js` (now built on the shared parts).
- `components.css`:
  - floor tiles as buttons, with a focus ring and an out-of-service state;
  - area titles and bill lines;
  - the order-panel offset as a variable (`--ub-order-offset`, larger on the taller tab header).
- Icon sprite: adds `arrow-right-left`, `merge`, `concierge-bell` and `circle-x` (65 icons).
- `vite.config.js`: the page entry.
- Tests: the "Soon" counts in `F1ShellAuthTest`, `f1-flows.mjs` (owner 12) and an `F2aPosSalesTest` comment.

Bundle: `tables.js` is 6.0 KB gzip, and the shared modules are split out by Vite.

## 3. Tests (real results, 2026-12-08)

| Suite | Result |
|---|---|
| `tests/Feature/Frontend/F2bTablesTest.php` | **6 passed** (116 assertions). Covered: pages per role (stock manager 403, guest redirected); manager actions, discount and override only for managers, close for everyone, no cost fields, the D-071 debtor section; another organization's tab is 404; navigation current on floor and tab; nonce CSP and no inline code |
| Frontend folder (F0–F2b) | 54 passed |
| Full Laravel suite | **288 passed, 7 skipped, 1 failed**. The failure is the **pre-existing B9 parity date drift** in `ReportsDashboardParityTest` (F0 report §6.1), not caused by F2b. This run started before two last view fixes (the tab title, the table order); the frontend folder and the F2b browser run were repeated after them |
| Pint | passed |
| Browser `f2b-tables.mjs` (throwaway `umucyo_f1_browser_test`, floor seeded through `/api/v1`) | **49/49** flow and keyboard checks; **32/32** matrix (`/tables` and a tab × 8 widths × 2 themes: axe WCAG 2.2 AA with no serious/critical findings, no horizontal overflow, no console/CSP errors) |
| F2a / F1 / F0 browser regression | 60/60 + 64/64; 35/35 + 80/80; 32/32; 27/27 |
| Legacy (PHP 8.2, `umucyo_live1011_test`) | Lint and path checks OK; cross-tenant 42/0; reference 92/0; login 15/0; acceptance 31/0; render OK. The fingerprint file was saved and restored (byte-identical) |

Browser flows (real API; stock and payments checked through the API):

- **Cashier:**
  - The floor, its chips and the open-only filter (kept in the URL); out of service is disabled.
  - Opening T-01 with a waiter.
  - Two taps make 2 on one line, with no stock taken. + and −, then removing a line.
  - Serving bills 2 × 600 and takes 2 from stock.
  - A partial payment of 500 leaves 700 due and the tab open. A second round with a unit choice brings it to 1,900.
  - Settling with an unserved round is refused with the server's message.
  - A lost answer, then a retry: exactly 500 + 900 + 1,000 recorded, the tab closed and T-01 free again.
  - A debtor closes T-02 with 600 on credit.
  - An empty tab can be closed.
  - Serving more than in stock is refused; nothing is billed and stock is unchanged.
- **Manager:**
  - A short void reason is refused. Voiding every line returns its stock, and the tab may then be closed.
  - Move I-01 → I-02, then merge a T-01 tab in (due 1,200). The discount preview goes to 1,000.
  - The floor shows the results.
- **Stock manager:** 403.
- **Keyboard:**
  - Tab to a free table (visible focus), Enter opens the dialog with focus inside, Escape closes it.
  - Enter on "Open tab", Enter on a product adds it, Enter on Serve bills the round.

Not run: real printer output.

## 4. Visual review

Fixed during the review:

- At 320 px the tab's meta line ran off the screen (it used the no-wrap number style).
- On desktop the taller tab header pushed the pay button below the window. The panel offset is now larger on the tab page.
- Served bill lines inherited the order-line grid areas and broke apart.
- Free table tiles had no visible focus ring, because their "no shadow" style removed it.
- The top bar showed "Tab 40" instead of the table code.
- Tables were listed newest first (legacy order); they are now sorted by code.

Screenshots at 375 / 768 / 1440 px in both themes: `docs/reports/f2b-screens/`.

## 5. Quality gates

| # | Gate | Result |
|---|---|---|
| 1 | Professional SaaS look | pass – screenshots |
| 2 | Visual hierarchy | pass – state in words on every table; the amount due and the pay button dominate the tab |
| 3 | Design-system consistency | pass – tokens only, `x-ui.table-tile` markup, the POS components shared |
| 4 | Desktop, tablet, mobile | pass – 32/32 matrix |
| 5 | States | pass – §1 |
| 6 | Understandable workflow | pass – draft → serve → pay, with the button saying what happens |
| 7 | Permissions | pass – manager actions, discount and override follow the abilities; the API re-checks |
| 8 | Accessibility | pass – axe, keyboard walkthrough, tiles with labels and visible focus |
| 9 | Existing behaviour | pass – no API change; all suites green apart from the pre-existing drift |
| 10 | Performance | pass – one request per tap, writes queued in order; 6.0 KB gzip |
| 11 | Offline | as approved – online only until F7; writes pause offline |
| 12 | Real browser review | pass – §4 |

## 6. Open items for the owner

1. **API rate limit (finding F2b-1):** the API allows 60 requests a minute per user (`AppServiceProvider` `api` limiter). On a tab every tap is one request, plus the page loads and the 30 s floor refresh. Normal staff stay under it, but a waiter adding many items very fast at a busy moment could be told to slow down: the app shows the message and reloads. The browser test had to pace itself under this limit. **Recommendation:** raise the limit for signed-in staff (for example 120–180 a minute), as P-061 did for sync. This is a backend change and needs your approval; it is not part of F2b.
2. Accept F2b, then commit on request (the fingerprint file and `SyncApiTest.php` stay out).
3. Still open from earlier: the B9 parity date drift fix, deleting the throwaway databases, and recording the F2a push (`a643661`) in the decision log, which this report's docs update does.

## 7. Testing links

- `http://localhost:8001/tables` – the throwaway database. Areas "Terrace (test)" and "Inside (test)", tables T-01…T-03, I-01, I-02 and I-09 (out of service); I-02 has an open tab with a bill.
  - Accounts: `f1_cashier`, `f1_manager` (manager actions), `f1_owner`, `f1_stock` (refused).
  - The test password is in `platform/tests/Browser/f1-seed.php`.
- `http://localhost:8000/tables` – `umucyo_dev`, with your own development account. It shows that copy's real tables.
