# Rollback Plan

**Status: Proposal (2026-11-27).** Every stage must have a tested rollback before it starts.

## 1. Mechanisms

| Mechanism | Use | How |
|---|---|---|
| Git revert | Code changes (legacy or `platform/`) | Revert the stage's commits on its branch; redeploy the previous release |
| Release symlink | Production code | `current` → previous `releases/<ts>`; reload PHP-FPM |
| Routing switch-back | A module moved to Laravel | Add the module's name back to the legacy allow-list (Nginx/Apache), remove its redirect, and set its flag back to `legacy`. The legacy app serves it again on the same DB |
| DB restore | Schema change gone wrong (DDL auto-commits) | Restore the pre-stage verified dump; replay is not needed while financial tables are empty, otherwise follow §3 |
| Forward fix | Small schema issue | A new additive migration (preferred over restore once real data exists) |

## 2. Per stage

| Stage | Rollback | Data risk |
|---|---|---|
| S0 | Remove the deny rules, `.gitattributes` and CLI guards (revert) | None |
| S1 | Revert the code; rows written meanwhile keep a correct `organization_id` (harmless) | Low |
| S2 (migration 003) | Restore the pre-003 dump, **or** forward-fix (drop only the newly added *constraints/indexes*, never data) | Medium: rehearse on a copy first |
| E (MariaDB 10.11) | Switch back to the untouched old XAMPP and its 10.4 data directory | None if the old install is kept |
| L0 | Disable `platform/` routes; legacy login is still available | None (additive tables only) |
| L1–L9 | Routing switch-back per module. Laravel wrote to the same tables with the same rules, so legacy reads them normally (parity guarantees compatible rows) | Low; verify with the reconciliation report |
| L8 offline | Route `sync/*` back; the queued client items keep their `client_id`, so a replay is idempotent | Low |
| L10 | Keep the legacy code deployable for the observation window; restore routes | Low |

## 3. If real transactions exist when rolling back a schema change

1. Freeze writes (maintenance page).
2. Dump the current DB (it is newer than the backup).
3. Prefer a forward fix. If a restore is unavoidable, restore the pre-change dump and
   re-apply the transactions recorded since, from the current dump, using an approved,
   reviewed script.
4. Reconcile: stock movements vs product stock, cash expected vs transactions, debts vs
   payments.

## 4. Drills

A restore drill before S2 and before E: restore the latest dump into a scratch DB, run
the legacy test suite, and record the time taken and the result in `PROJECT_STATUS.md`.
