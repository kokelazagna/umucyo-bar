# F7 – Offline mode on the new app: proposal (2026-12-17)

Status: **approved as recommended (D-132). F7a built (`F7A_OFFLINE_REPORT.md`, D-133) and accepted (D-134); F7b built (`F7B_OFFLINE_REPORT.md`, D-135) and accepted (D-136).** Asked for by D-131 ("Offline mode before").
**[V]** = checked in the code or database on 2026-12-17.

## 1. Goal

When the internet drops, the bar keeps selling. When it returns, everything is sent to the server **exactly once**, and the server
checks each action as if it were done online. Nothing is lost silently.

## 2. What exists [V]

- **Ready:** `GET sync/data` and `POST sync/push` (B10, accepted): keys are unique, a repeat answers "duplicate", a refused action can
  run again, roles and waiter areas are checked, and sync has its own limit of 300 requests a minute.
- **Ready:** the design of the status bar (`x-ui.offline-bar`), the PWA icons of the old app, and one idempotency key per sale,
  payment and waiter order on the new pages.
- **Missing in the new app:** service worker, manifest, saved catalogue, queue, status bar behaviour. Today the POS only pauses.
- The online sale and the sync use the **same key table** (`sync_log`). So a sale whose answer was lost on a bad connection can go
  into the queue with the key it already has: if the server did save it, the sync answers "duplicate" and no second sale is made.

## 3. What works offline

| Action | Offline | Note |
|---|---|---|
| Open the app and the pages POS, Tables, open tabs, Take an order, Expenses | Yes | After the person has signed in once online on that device |
| POS sale: cash or Mobile Money, paid in full, walk-in | Yes | |
| Waiter's order for a table (Take an order) | **Yes, new** | See 4.4 |
| Round on an open tab | Yes | Sent as one order, see 4.4 |
| Payment of a tab that was open before the outage (cash or Mobile Money) | Yes | |
| Payment of a tab first opened during the outage | No | Use a POS sale, or wait for the connection |
| Expense: cash or Mobile Money (owner, manager) | Yes | |
| Credit, card, bank, customers, opening or closing the cash session, cancel, void, transfer, merge, stock, purchases, reports, administration | No | The page says so clearly |

## 4. How it is built

### 4.1 Pages and files
- `public/sw.js` at the root, written by the build with the exact file list and a version. Files: saved copy first. Pages: network
  first, saved copy when offline. API answers and the platform console are never cached by it.
- Manifest and icons, so the app can be installed on a tablet.
- A page saved for one person is never shown to another: saved pages and data are cleared at sign-out and when another person or
  another bar signs in.

### 4.2 Knowing that we are offline
The browser's own signal is wrong when Wi-Fi works but the internet does not. The app will treat a failed or too slow request (10
seconds, to be tuned) as offline, offer **Save on this device**, and check quietly until the server answers.

### 4.3 The queue
- Saved in IndexedDB, in order, with key, time, person and bar. The browser is asked to keep the storage permanently.
- **Each action is sent only while the same person is signed in to the same bar.** Otherwise a sale would be recorded under the wrong
  cashier, or be refused in another bar and its key used up there. The bar shows "2 actions of Grace are waiting".
- "Too many requests" waits and continues (closes O9). An ended session asks to sign in again and then continues. The session lasts 30
  minutes, so this will happen after most longer outages.
- Waiting sales reduce the stock shown on that device.
- **Needs attention** lists each refused action with its reason, Retry and Discard.

### 4.4 Table orders: one new action type
The old app sends a round as several actions (each drink, then "serve"). If one drink is refused, the rest is still served. The new
app already has `POST tables/orders`, which opens the tab, adds the drinks and serves in one step, all or nothing. Proposal: let the
sync accept it as a new type **`table_order`**, with the same rules (a waiter only on their own tables). The old types keep working.
This is the only server addition. **No database change:** `sync_log.action_type` is free text.

## 5. Limits to know before deciding

1. **A refused sale after the customer has left.** If two devices sell the last beer offline, or a price changed during the outage, the
   server refuses the second sale although the money is in the drawer. It stays in Needs attention; a manager corrects the stock, or
   records the sale again at the right price. Advice: do not change prices during an outage.
2. **Time of the sale.** The server records a sale when it is **sent**, not when it was made, and in the cash session open at that
   moment [V]. A sale made at 23:50 and sent at 08:00 counts on the next day. The time it was made is kept in `sync_log`.
3. **Closing the cash session** with sales still waiting makes the count wrong. The page will warn for its own device; it cannot see
   what waits on others.
4. **HTTPS is required.** Offline mode works on `localhost` and on the real server with HTTPS, not on `http://192.168…`.
5. A lost or wiped tablet loses what was not sent yet.

## 6. Questions for the owner

| # | Question | Options | Recommended |
|---|---|---|---|
| Q1 | Build as described in sections 3 and 4, with the new `table_order` type? | a) yes · b) without waiter orders offline | **a** |
| Q2 | Which day does a late-sent sale count on? | a) when it is sent, as in the old app, and show "made offline at 23:50" on the sale · b) when it was made (changes a financial rule: closed days and cash sessions would change afterwards) | **a** |
| Q3 | Signing out with actions waiting | a) send them first; if that is impossible, warn and **keep them locked** for that person's next sign-in · b) old rule: warn, then delete | **a**: they stand for money already received. Saved pages and products are still deleted |
| Q4 | What the customer gets offline | a) the screen shows "Saved on this device"; the receipt is printed after sending · b) also print a slip marked "not yet recorded" | **a** |
| Q5 | Who may discard a refused action | a) only owner or manager · b) the person who made it | **a** |

## 7. Steps and proof

- **F7a:** service worker, install, saved pages, status bar, queue, POS sales, sign-out.
- **F7b:** tables, waiter orders, tab payments, expenses, the warning when closing the cash session.

Each step is shown for acceptance. Proof required:
- server tests: `table_order` accepted, refused, repeated, per role, waiter on a table that is not theirs, another bar;
- a browser script that really cuts the connection: open the app offline, sell three times, reload, reconnect, exactly three sales; lost
  answer; repeated key; refused sale; ended session; change of person and of bar; "too many requests";
- phone, tablet and desktop widths, both themes, keyboard; then the full suite again.

Way back: a version of `sw.js` that removes itself returns the app to online only; the server part stays compatible.

When F7 is accepted, the landing page may say that the app works without internet (today it must not).
