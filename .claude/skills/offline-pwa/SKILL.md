---
name: offline-pwa
description: Preserve Umucyo Bar's offline capability – service worker (public/sw.js), manifest, IndexedDB cache and queue (public/assets/js/offline.js), offline POS, table rounds and tab payments, expenses, the sync queue (sync/data, sync/push, sync_log), idempotency, retries, authentication recovery and logout cleanup – with the server always authoritative. Use when changing these files, offline-capable screens, sync endpoints or cached data, porting sync to Laravel, or when offline actions duplicate, get lost or fail to sync.
---

# Offline / PWA

## Purpose

Let the bar keep selling when the internet drops, and sync exactly once, safely, when
it returns.

## When to use

- Changes to `sw.js`, `manifest.webmanifest`, `offline.js`, `pos.js`, `draft_round.js`,
  the offline status partial, `sync_controller.php` or `sync_service.php`.
- Changes to POS, table, tab-payment or expense screens and their cached data.
- Migrating the sync endpoints or offline screens to Laravel/Blade.

## Workflow

1. Read `docs/OFFLINE_MODE.md`, then the affected component(s).
2. Identify which side changes: SW, client JS or server. Keep the request/response
   contract backward compatible (`status`: accepted | rejected | duplicate, `client_id`,
   `message`), because devices may hold items queued by an older version.
3. Shell/asset changes: bump `VERSION` in `sw.js` and confirm that `activate` deletes the
   old `bssbms-shell-*`/`bssbms-pages-*` caches. New assets needed offline (fonts, icons,
   CSS) are added to the shell cache.
4. IndexedDB changes: bump `DB_VERSION` with an `onupgradeneeded` path that keeps the
   existing queued items.
5. A new offline action type: client + server whitelist (`sync_run_action`) + role check
   + organization check + docs. It must call the existing service function in a
   transaction.
6. Laravel: keep the `sync/data` and `sync/push` URLs (or redirect), reuse `sync_log`, and
   reuse the same business services.
7. Test (see Verification).

## Project-specific requirements

- Every queued action gets a unique `client_id` once, on the device. Retries reuse it.
- The server records the `client_id` in `sync_log` **before** running the action
  (UNIQUE `uq_sync_client`). A duplicate returns `duplicate` and creates nothing.
- **The server is authoritative**: it re-checks CSRF, session, role, organization, stock,
  prices and the open cash session with the same functions as online.
- Allowed offline: POS sales (cash/Mobile Money, walk-in only), draft rounds and served
  confirmation, tab payments (cash/Mobile Money), expenses (cash/Mobile Money).
  Everything else is clearly marked online-only.
- Retries are in order and safe to repeat. Rejections appear in "Needs attention" with
  the reason and Retry/Discard; nothing is dropped silently.
- Expired session/CSRF during sync: prompt for re-login, then continue automatically
  with the queue intact.
- Logout clears the snapshot and queue, with a warning if items are unsynced. No
  passwords are stored offline.
- `sync/data` snapshots are organization-scoped.
- The service worker is served from the app root (`.htaccess`) so its scope covers the
  whole app.

## Safety restrictions

- Never weaken idempotency, never let the client decide prices, stock or tenant, and
  never bypass server validation for offline items.
- Never clear users' queues as part of an upgrade.

## Verification

- `tests/browser/offline.spec.js` (Node + Playwright, setup in `tests/browser/README.md`;
  `BASE` must point to the current local URL): SW control, cached POS offline, 3 offline
  sales sync exactly once, a duplicate retry creates nothing, a rejected action is
  listed, logout clears the data.
- Manual: DevTools → Application (SW, Cache Storage, IndexedDB). Go offline, sell,
  reload, go online, then compare `sync_log` and `sales` counts.
- State which checks ran and which were skipped (e.g. Node/MySQL/test user missing).

## Deliverables

- A change summary per component, version bumps and compatibility notes for queued
  items.
- Test results with real output, plus skipped checks and reasons.
