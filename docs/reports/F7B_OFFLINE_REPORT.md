# F7b – Offline tables, waiter orders, payments and expenses (2026-12-17)

Status: **accepted by the owner on 2026-12-18 (D-136); built as D-135.** Plan: `F7_OFFLINE_PROPOSAL.md`, approved as D-132. Follows
`F7A_OFFLINE_REPORT.md`. The live database was not touched. No schema change, no new package, protected files unchanged.

## 1. What it does

| Situation | What happens |
|---|---|
| After one sign-in with the internet | Tables, open tabs and Take an order are ready offline (owner, manager, cashier, waiter); Expenses too (owner, manager) |
| Waiter takes an order offline | Products first, then one of their tables. The order is saved on the device and the table shows "Order waiting" |
| Round on an open tab | Taken in the page and sent as one order. A round that was being taken when the internet dropped is continued |
| Payment of a tab opened before the outage | Cash, or Mobile Money with its reference; in full or in part. Orders waiting here are counted in the amount due |
| Payment of a tab first opened during the outage | Not possible: use a sale at the point of sale, or wait (D-132) |
| Table paid offline, new guests sit down | Their order opens a new bill; it never lands on the old one |
| Tab closed, merged or paid elsewhere meanwhile | The order is refused with the reason and waits in "Review". It is not put on other guests' bill. A moved tab is followed |
| Expense offline | Cash or Mobile Money, with an existing or a new category. Bank and card need the internet |
| Closing the cash session | The close window warns when work saved on **this device** is not in the records, with the cash it stands for. Other devices cannot be checked |
| Needs the internet | Credit, card, bank, void, move, merge, change waiter, opening or closing a cash session, lists and reports. The pages say so |

## 2. How it is built

- **Server:** one new sync type `table_order` (`ProcessSyncItem`), which runs the same `PlaceTableOrder` as the online page: ability
  `tables.order`, the waiter's own tables, stock, prices, one transaction. The payload may name
  - `session_id`, the tab it was taken for, or `not_session_id`, a tab already paid on that device;
  - `draft`, the server's lines of the round it already counts (ids, and the keys of adds whose answer was lost). Only those are replaced. If
    somebody else added to the round, or part of it was served, the order is refused; if exactly this round was served, nothing is billed again.
- `table_settle` accepts `discount: null`: the stored discount stays. The old client is unaffected: a missing discount still means 0.
- `GET sales/{id}`: `made_offline_at` also covers table bills (the last payment taken offline).
- **Pages:** `resources/js/offline/floor.js` joins the last floor and tab with what waits here. `/tables/tabs` is the tab page without a tab; the
  service worker shows it for any tab number, so no bill is stored as a page.
- **Expenses** have no key online. The page asks the server first (`/up`); only when that fails is the expense saved here. If the answer of an
  expense is lost, the same expense is not saved again: the page asks to check the list.

## 3. Tests (real results, 2026-12-17)

Final code, each browser script run alone against the throwaway database:

| Check | Result |
|---|---|
| Full Laravel suite | 437 passed, 8 skipped, 0 failed (11 new tests, `OfflineTableOrderTest`) |
| `f7b-offline.mjs`, connection really cut by a proxy | 63/63: waiter order, round, serve and payment offline, lost answers, refusals, cash close warning, 8 widths x 2 themes, keyboard |
| `f7a-offline.mjs` | 56/56 |
| `f2a-pos-sales.mjs` | 59/59; matrix 61/64 to 63/64 on the final code. The missing pages hit the limit of 60 API requests a minute: each fresh test browser now also saves the floor (up to 6 requests). A real device does this once every two minutes; 64/64 before the last change |
| `f2b-tables.mjs` | 49/49, matrix 32/32 |
| `f1-flows.mjs` | 35/35, matrix 80/80 |
| `f3-dashboard.mjs` | 53/53, matrix 48/48 |
| `f4a-catalogue.mjs` | 72/72, matrix 96/96 |
| `f5-reports.mjs` | 74/74, matrix 112/112 |
| `f4b-inventory-purchases.mjs` | 8/8, matrix 113/128: the same 15 purchase page layout failures as before F7a (open follow-up) |
| Case-sensitive paths, `pint` | passed |

Updated checks: `f2b-tables` now expects a payment whose answer was lost to be kept on the device and sent again (one payment, as before);
`f7a-offline` finds the POS link on the No connection page by its address.

Found by testing and fixed: after sign-in the pages were saved before their data, so a POS opened offline right away could be empty; now the data
comes first and one failing step does not stop the others.

**Not tested:** a real phone or tablet, iPhone/Safari, Firefox, an HTTPS server, several real devices at once. The old app's own tests were not run;
its code is unchanged.

## 4. Good to know

- A device shows only what it knew when the internet dropped plus its own work. Two devices can serve the same table; the server puts both on the bill.
- Prices and stock are checked when an order arrives. A refused order stays in "Review"; only an owner or manager can discard it (Q5).
- The floor is refreshed every two minutes on any page, every 30 seconds on Tables. A tab not opened on the device shows its amounts, not every line.
- Saying on the landing page that the app works without internet is still the owner's choice, after acceptance.
