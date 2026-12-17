# F7a – Offline selling on the new app (2026-12-17)

Status: **accepted by the owner on 2026-12-17 (D-134).** Plan: `F7_OFFLINE_PROPOSAL.md`, approved as D-132.
Runs on the copies only; the live database was not touched. No schema change, no new package, protected files unchanged.

## 1. What it does

| Situation | What happens |
|---|---|
| After one sign-in with the internet | The point of sale is ready for offline use, even if it was not opened |
| Internet drops | The POS opens and sells from the saved products. A bar at the bottom says "You are offline" |
| Sale offline | Cash or Mobile Money, paid in full. "Saved on this device". Credit, card and bank are refused with the reason |
| Stock shown | Goes down by the sales that wait on the device |
| Page reloaded or tablet restarted | The waiting sales are still there. After a reload the open order is too |
| Internet returns | Sales are sent by themselves, in order, each exactly once |
| The answer of a sale is lost | The sale waits under the same key and is sent again: one sale, never two |
| Sale refused (price or stock changed) | "Review" shows the reason, with Send again. Only an owner or manager can discard (Q5) |
| Session ended meanwhile | The bar asks to sign in, then sends |
| Sign-out with waiting sales | Sends first; if that is impossible, warns. The sales stay for that person only (Q3). Saved pages and products are deleted |
| Somebody else, or another bar, signs in | The waiting sales are not sent under the wrong name or bar |
| Sale details and receipt | "Made offline" (receipt: "Sold at") shows when the sale was made; it counts when it was sent (Q2) |
| Other pages offline | "No connection", with a link to the POS |
| Install | The app has a name, icons and a manifest, so a browser can offer to install it |

## 2. How it is built

- `resources/js/offline/sw.js` → `public/sw.js`, written by `npm run build` with a version and the file list (git-ignored, like `public/build`).
  Built files: saved copy first. Pages: server first, the saved copy only for `/pos`. API answers and `/platform` are never cached.
- `resources/js/offline/store.js`: IndexedDB `umucyo_offline` (queue; last products and cash session).
  `resources/js/offline/index.js`: connection, queue, sending, bar, sign-out.
- "Online" means the server answers. Wi-Fi without internet counts as offline; `/up` is asked every 10 s.
- `POST sync/push` accepts `user_id` and `organization_id`. They are **only compared** with the session: a difference answers 409, nothing
  runs and no key is used up. The tenant context still comes only from the session.
- `GET sales/{id}` gives `made_offline_at`, read from the existing `sync_log`.

## 3. Tests (real results, 2026-12-17)

Final code, each browser script run alone against the throwaway database:

| Check | Result |
|---|---|
| Full Laravel suite | 426 passed, 8 skipped, 0 failed (4 new tests, `OfflineClientTest`) |
| `f7a-offline.mjs`, connection really cut by a proxy | 56/56, including 8 widths x 2 themes, axe and keyboard |
| `f1-flows.mjs` (sign-in, sign-out, switch of bar) | 35/35, matrix 80/80 |
| `f2a-pos-sales.mjs` | 59/59, matrix 64/64 |
| `f2b-tables.mjs` | 49/49, matrix 32/32 |
| `f3-dashboard.mjs` | 53/53, matrix 48/48 |
| `f4a-catalogue.mjs` | 72/72, matrix 96/96 on the rerun; one earlier run missed a 5-second message |
| `f5-reports.mjs` | 74/74, matrix 112/112 on the rerun; one earlier run stopped on a page timeout |
| `f4b-inventory-purchases.mjs` | 8/8, **matrix 113/128. The same 15 fail on the commit before F7a (`d64a270`)** |

The 15 are: New purchase overflows at 768 and 1024 px (4); the purchase invoice table is too wide at 320 to 390 px (6); the script expects a dark
invoice, which is always light (5 more). Not changed here.

Updated checks: `f1-flows` expected the menu and start page from before D-102 and D-123; `f2a-pos-sales` follows the new behaviour after a lost
answer, repays its test customer's debt and no longer depends on leftover products.

Found by testing and fixed: after "too many requests" the app waited longer than the server asked; a background request could have written the old
session back during sign-out or a switch of bar, so the app now waits for its own requests first.

**Not tested:** a real phone or tablet, installing the app, iPhone/Safari, Firefox, HTTPS on a real server, and the old app's own tests (the old app
was not changed).

## 4. Limits to know

1. **A waiting sale exists only on that device.** Clearing the browser's data, a private window or a lost tablet loses it. The app asks the
   browser to keep the data, but a browser can refuse. Send before closing the day.
2. Waiting sales are kept from other people by the app, but they are **not encrypted**. They hold products, amounts, payment references
   and the seller's name; no passwords.
3. A price change during an outage makes the sale refused, because the money no longer matches. Record it again, then discard the old one.
4. Closing the cash session while sales wait on a device gives no warning yet: they then need another open session (F7b).
5. Offline needs HTTPS on the real server. Nginx must send `sw.js` with `Cache-Control: no-cache` (for the server step).
6. The first sign-in on a device, and signing in itself, need the internet.

## 5. Next: F7b

Tables, waiter orders (`table_order`), tab payments, expenses, and the warning when a cash session is closed with waiting sales.
