# Migration 004 plan: names belong to each bar

Date: 2026-12-15. Status: **approved and done on the three copies (D-126). The live database is unchanged.**
Labels: **[V]** read today from the databases or the code, **[R]** recommendation, **[A]** assumption.

## 1. The problem

Five names may exist only **once on the whole platform** [V]:

| What | Old platform-wide rule (to remove) | Rule per bar that stays |
|---|---|---|
| Product category | `categories.name` | `uq_categories_name_org` (organization, name) |
| Expense category | `expense_categories.name` | `uq_expense_categories_name_org` (organization, name) |
| Service area | `bar_areas.uq_area_name` | `uq_bar_areas_name_org` (organization, name) |
| Product barcode | `products.barcode` | `uq_products_barcode_org` (organization, barcode) |
| Table code | `bar_tables.uq_table_code` | Only `uq_bar_tables_area_code` (**area**, code): see section 3 |

So the second bar that adds "Beer", "T1" or the barcode of a common drink is refused, and learns that someone else
uses it. This blocks public sign-up (O35) and closes O25.

## 2. The change

One new Laravel migration that removes five unique indexes and nothing else:

```sql
ALTER TABLE categories         DROP INDEX name;
ALTER TABLE expense_categories DROP INDEX name;
ALTER TABLE bar_areas          DROP INDEX uq_area_name;
ALTER TABLE products           DROP INDEX barcode;
ALTER TABLE bar_tables         DROP INDEX uq_table_code;
```

- No row, column, table, foreign key, amount or history is touched.
- No foreign key refers to these columns: every foreign key in the database points to an `id` [V].
- The per-bar rules already exist in the live database and in both copies [V], so duplicates inside one bar stay refused.
- `up()` first checks that each per-bar index exists, and stops before changing anything if one is missing. It skips an
  old index that is already gone, so a run that was interrupted can be repeated (MariaDB commits each `ALTER` at once).
- The tables are small (the largest is `bar_tables`, 162 rows in the live database [V]), so the change takes moments [A].

## 3. The one exception: table codes

`bar_tables` has no organization column; a table belongs to a bar through its area [V]. Without the old rule, one bar
could have "T1" in two areas, which would confuse waiters. Today that is refused.

**[R]** Keep it refused in the new app: `FloorController::storeTable` and `updateTable` lock the organization row, look
for the code in all areas of that bar, and answer the existing message "That table code already exists." The lock stops
two people adding the same code at the same moment. No new column is needed.

The alternative, an organization column on `bar_tables` with its own unique rule, is stricter, but the legacy app does
not fill that column, so its "add table" would need changing. Not worth it now.

## 4. Effect on the legacy app

- **Until the cutover: none.** The live database is not part of this step (section 6).
- Afterwards, as the fallback, it keeps working: its category check is already per bar, its barcode message matches the
  remaining rule too, and its only lookup of a table by code (`find_table_by_code`) is not used anywhere [V].
- One small difference if it is ever used as the fallback: it would accept the same table code in two areas of one bar.

## 5. Not included: numbers

Record numbers (products `PRD-`, suppliers `SUP-`, customers `CUS-`, expenses `EXP-`, purchases and receipts) also
share one sequence and have platform-wide rules. They **do not block** a second bar, because both apps always take the
next free number on the platform [V]. The effects are:

- a new bar's first receipt of the day may be number 13, and an owner could guess how busy the platform is;
- with many bars, two may take the same number at the same moment. Receipts, purchases and expenses try again by
  themselves; products, suppliers and customers show an error and must be saved again.

**[R]** Change these in a separate step (005), after the legacy app no longer writes, because both apps must use the
same numbering while they share a database. Do it before there are many bars.

Staying unique on the whole platform, on purpose: usernames, e-mail addresses, organization addresses (slugs), role
names and offline action ids (`sync_log.client_id`).

## 6. Where and in what order

| Step | Database | When |
|---|---|---|
| 1. Backup and restore check | `umucyo_dev` | First |
| 2. Rehearsal: run, undo, run again | A new scratch copy restored from that backup | Before any other copy |
| 3. App change (section 3) and tests | Code | Same commit |
| 4. Run the migration | `umucyo_laravel_test`, `umucyo_f1_browser_test`, then `umucyo_dev` | After the rehearsal passes |
| 5. Live `bar_management_db` | **Not now.** With the other new-app migrations at the cutover | Separate approval and a fresh verified backup |

Laravel refuses to touch the live database, and this step does not change that.

**Backup:** `mysqldump --single-transaction --routines --triggers` to `database/backup/` (never committed). It must be
complete (`-- Dump completed`), restored into the scratch copy, and equal in row counts.

**Compared before and after:** row count of every table, money totals (sales, payments, purchases, cash, debts,
expenses), total stock, the list of foreign keys, and the list of indexes. The only allowed difference is the five
removed indexes.

## 7. Undo

- `down()` puts the five rules back. It first looks for names used by two bars and refuses, listing the tables, if there are any.
- So the undo is simple **until two bars share a name**. After that, going back would mean renaming a bar's data, so
  the answer is a forward fix, not an undo.
- Last resort on a copy: restore the backup, which loses everything entered since.

## 8. Tests

1. Two bars each add the category "Beer", the expense category "Electricity", the area "Terrace", the table "T1" and the same barcode: all accepted.
2. The same bar adds each of them twice: all refused, with the same messages as today.
3. The same table code in two areas of one bar is refused, on adding, renaming and moving a table.
4. Two requests adding the same table code at the same moment: one succeeds.
5. A bar never sees or changes the other bar's record with the same name (cross-tenant), including a barcode scan in the point of sale, table tabs and offline sync.
6. The migration stops safely when a per-bar index is missing; the undo refuses when two bars share a name.
7. The full Laravel suite and the parity tests; the legacy tests (`legacy_reference_test`, `cross_tenant_test`) on a changed `*_test` copy.
8. Real browser: register two bars and set up the same categories and tables in both.

## 9. Risks

| Risk | Answer |
|---|---|
| A query somewhere finds a record by name without checking the bar | None found in use today [V]; test 5 guards it |
| Interrupted halfway | Nothing is lost; run it again |
| Removing the wrong index | Names are fixed in the migration and the before/after index list is compared |
| Public sign-up opened before the live change | It stays switched off online (`LANDING_REGISTRATION`); the cutover checklist must include this migration |

## 10. Decisions for the owner

| # | Question | Recommendation |
|---|---|---|
| N-Q1 | Remove the five platform-wide name rules | Yes |
| N-Q2 | Where | The three copies now; the live database at the cutover, with its own approval |
| N-Q3 | Same table code in two areas of one bar | Keep refusing it, checked by the app |
| N-Q4 | Numbers per bar (receipts, products and others) | Later, as a separate step |

After this, public sign-up still needs e-mail verification (O36), a demo contact (O37), and privacy and terms texts (O38).

## 11. Result (2026-12-15) [V]

- Laravel suite afterwards: see `PROJECT_STATUS.md`; two older tests that described the platform-wide rules were updated.
- Backups of the three copies in `database/backup/*_before_names_per_bar_20261215_105439.sql`; the
  `umucyo_dev` one was restored into `umucyo_names_rehearsal_test` and is identical (row counts, checksums, totals, keys).
- Rehearsal: run, interrupted run, undo (identical to the start), undo refused while two bars share a name, run
  refused when a per-bar index is missing. Laravel's `migrate:rollback` is blocked in this project, so the undo was
  rehearsed by calling the migration's `down()` directly on the scratch copy.
- On each copy the only difference is the five removed indexes: same row counts, table checksums, totals and foreign keys.
- `bar_management_db`: read before and after, identical.
- Legacy tests on the changed scratch copy: reference 92/92, cross-tenant 42/42.
- New tests: `NamesPerOrganizationTest` (4), one table code added in four areas at once (`TablesConcurrencyTest`, on
  demand), and two self-registered bars in a real browser (`tests/Browser/two-bars.mjs`, 14 checks).
