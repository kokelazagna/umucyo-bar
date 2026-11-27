# S0 Safety – Implementation Plan (awaiting owner approval)

**Date:** 2026-11-27 · **Status: NOT IMPLEMENTED.** Every fact below was verified
read-only on this machine [V]. Recommendations are [R], assumptions [A].

## 0. Pre-implementation state [V]

| Check | Result |
|---|---|
| `git branch --show-current` | `phase-3-saas-modernization` |
| `git diff` / `git diff --cached` | **empty** (no tracked file modified, nothing staged); no stashes |
| `git status --short` | Untracked only: `.claude/`, `CLAUDE.md`, `DECISIONS.md`, `PROJECT_STATUS.md`, `docs/architecture/`, `docs/design/`, `docs/migration/`, `docs/operations/` (36 files, all documentation/configuration from this session) |
| Protected files (`.htaccess`, `dev_router.php`, `app/Helpers/tenant_context.php`, `app/Middleware/auth.php`, `app/Models/stock_model.php`, `app/Models/user_model.php`) | All byte-identical to `HEAD` (`git hash-object` = `git rev-parse HEAD:<file>`) |
| `.gitattributes` | Does not exist |
| Environment | PHP 8.2.12 (CLI and Apache), MariaDB 10.4.32, Apache 2.4.58, `C:\xampp`, Composer 2.9.5. See `docs/operations/ENVIRONMENT_REQUIREMENTS.md` §1.1 |

**Shared DB server [V]:** this MariaDB instance also hosts about 28 other databases from
other projects. Two are project-related and of **unknown origin**: `umucyo_bar` (1
table, `sync_log`, created 2026-11-14 20:21) and `bssbms_test_db`. S0 doesn't touch
them. The drill and test DBs use the new, non-colliding names `umucyo_restore_drill`
and `umucyo_test`. Every command names its target database explicitly.

**Branch rule:** before the first edit, run `git switch -c phase-3-s0-safety` from the
current branch. The untracked docs carry over unchanged. Nothing is committed unless
the owner asks.

## 1. Live exposure confirmed [V]

HEAD requests on **static files only** (no PHP test script was requested, because that
would execute it) to `http://localhost/umucyo-bar/` returned **200** for:
`.git/config`, `.git/HEAD` (the full source history is downloadable), `.env.example`,
`.gitignore`, `composer.json`, `README.md`, `CLAUDE.md`, `DECISIONS.md`,
`database/schema.sql`, `database/seed.sql` (seed password hashes),
`storage/logs/application-2026-11-27.log`, `docs/architecture/SYSTEM_AUDIT_2026-11-27.md`
(the vulnerability list), `.claude/skills/...`, `tests/browser/README.md`, and
`app/Views/layouts/main.php` (PHP view executed directly).
`.freebuff/` and `.github/` are also in the web root. `doc/` returns 403 (no index).

Legitimate paths that must stay reachable: `route.php` and all pretty URLs,
`public/assets/**`, `sw.js` and `manifest.webmanifest` (rewritten to `public/`).
Exports and backups are **streamed** by controllers (`report_controller.php:101,117`,
`backup_controller.php:43`), so `storage/` needs no web access. `asset()` serves only
`public/assets/` (`app_helper.php:26-29`). Apache allows `.htaccess` overrides
(`AllowOverride All`, `httpd.conf:273`).

## 2. Task classification

| Group | Tasks |
|---|---|
| **Safe without touching protected files** | **A1** (per-folder deny files), **B** (CLI guards), **C** (`.gitattributes` + LF working copy), **F** (inventory: **done**, documentation only) |
| **Requires explicit approval: protected file affected** | **A2** (root `.htaccess`: dotfiles, `.git/`, root metadata files) |
| **Requires database access** | **D** (dump = read; restore drill = creates the **new** isolated DB `umucyo_restore_drill`), **E** (creates the **new** test DB `umucyo_test`; the test writes only there, inside a rolled-back transaction) |
| **Requires additional owner decisions** | Whether to delete the classified test residue (D-011: separate approval, not part of S0); whether to keep or drop the drill DB after S0; where backups live long-term (§D proposes `C:\umucyo-backups\`) |

## 3. Tasks

### A1 – Private-folder protection (no protected file) — ✅ IMPLEMENTED 2026-11-27

**Result [V]:** on branch `phase-3-s0-safety` (created from `phase-3-saas-modernization`),
10 deny files were created exactly as specified. HEAD checks:
- **403 now:** `database/schema.sql`, `database/seed.sql`, `storage/logs/*.log`,
  `docs/.../SYSTEM_AUDIT_2026-11-27.md`, `tests/browser/README.md`,
  `app/Views/layouts/main.php`, `.claude/...`, `.github/workflows/quality.yml`,
  `.freebuff/`, `doc/`, `scripts/`. All 200 before, except `doc/` (403).
- **Still 200:** `auth/login`, `public/assets/{css,js,img}`, `sw.js`,
  `manifest.webmanifest`; `/` → 302 to the login page.
- CLI: `scripts/lint.php` gives the same single pre-existing error
  (`tests/_test_head3.php`, S3) with 125 files OK; `verify-case-sensitive-paths.php`
  passes.
- Protected files unchanged. No DB access. Not committed.
- **Still exposed until A2:** `.git/config`, `README.md`, `CLAUDE.md`, `composer.json`,
  `.env.example` (all 200).
- Pending: an owner smoke test (log in, open the POS); this was not automated because
  login writes audit rows to the real DB.

1. **Objective:** make internal folders unreachable over HTTP.
2. **Files to create (new):** `app/.htaccess`, `database/.htaccess`, `scripts/.htaccess`,
   `storage/.htaccess`, `tests/.htaccess`, `docs/.htaccess`, `doc/.htaccess`,
   `.claude/.htaccess`, `.freebuff/.htaccess`, `.github/.htaccess`.
3. **Current status:** none exist (only the root `.htaccess` exists).
4. **Exact change (each file):**
   ```apache
   # Internal folder: never served over HTTP (S0 safety).
   Require all denied
   ```
5. **Database impact:** none.
6. **Security impact:** closes C6 for `tests/`, `scripts/`, `database/` (SQL files,
   dumps), `storage/` (logs, backups, exports), `app/` (direct execution of
   views/controllers), `docs/` and `.claude/` (architecture and vulnerability details).
   It does **not** cover `.git/` or root-level files (see A2).
7. **Risk:** low. Possible breakage only if something links into these folders; grep
   found none. `public/` is untouched.
8. **Tests:** HEAD requests (static files only) expecting **403**:
   `database/schema.sql`, `storage/logs/<file>.log`, `docs/.../SYSTEM_AUDIT_2026-11-27.md`,
   `tests/browser/README.md`, `app/Views/layouts/main.php`,
   `.claude/skills/system-audit/SKILL.md`. Expecting **200**:
   `auth/login`, `public/assets/css/design.css`, `public/assets/img/icon-192.png`,
   `sw.js`, `manifest.webmanifest`. Then a manual login and POS page load, and
   `php scripts/lint.php` and `php scripts/verify-case-sensitive-paths.php` on the CLI
   (deny rules don't affect the CLI).
9. **Rollback:** delete the created `.htaccess` files.
10. **Protected file affected:** **no**.

### A2 – Root-level files and `.git/` (protected `.htaccess`) — ✅ IMPLEMENTED 2026-11-27 (approved, D-017)

**Result [V]:**
- Before: `.htaccess` = `HEAD` (`41367ac`), LF, 24 lines; copy saved in the session
  scratchpad (`htaccess.before-A2`). 11 root paths returned 200 on ports 80 and 8080.
- Change: the approved block was inserted after `Options -Indexes`. `git diff --numstat`
  = **+6 / −0** (the block plus one blank line), no other line touched, LF kept, nothing
  staged. The other 5 protected files are unchanged.
- **403 on both ports:** `.git/config`, `.git/HEAD`, `.gitignore`, `.gitattributes`,
  `.env.example`, `README.md`, `CLAUDE.md`, `DECISIONS.md`, `PROJECT_STATUS.md`,
  `composer.json`, `dev_router.php`, `.htaccess`.
- **Still working on both ports:** `/` → 302 login, `auth/login` 200, `public/assets`
  CSS/JS/img 200, `sw.js` 200, `manifest.webmanifest` 200, `route.php` 302; module URLs
  (`dashboard`, `pos`, `table`, `product`, `report`, `sync/data`) → 302 to login
  (unauthenticated). The A1 blocks still hold.
- Apache logs show only the expected `AH01630 client denied` entries from these checks.
- Rollback: remove the 6 added lines (or restore the saved copy); `git diff .htaccess`
  must then be empty. `php -S … dev_router.php` ignores `.htaccess` and is unaffected.

1. **Objective:** block `.git/`, dotfiles and root metadata files, which only the root
   `.htaccess` (or the XAMPP config) can cover.
2. **File:** `.htaccess` (**protected**, committed in `5bdf5ce`).
3. **Current status:** identical to `HEAD`.
4. **Exact change:** insert after `Options -Indexes` (line 11), with no other line changed:
   ```apache
   # S0: never serve VCS data, dotfiles or project metadata.
   RewriteRule (^|/)\.(git|github|freebuff|claude|env) - [F,L]
   <FilesMatch "^(\..+|composer\.(json|lock)|.+\.md|dev_router\.php)$">
       Require all denied
   </FilesMatch>
   ```
   (The existing `<Files ".ht*">` rule in `httpd.conf:295` already covers `.htaccess`.)
5. **Database impact:** none.
6. **Security impact:** closes source-history disclosure (`.git/`) and leakage of
   `README.md`/`CLAUDE.md`/`DECISIONS.md`/`.env.example`/`.gitignore`/`composer.json`. It
   also pre-protects a future `.env`.
7. **Risk:** low–medium. A `FilesMatch` applies to subfolders too, so any `.md` under
   `public/` would become unreachable (none exist [V]). `RewriteBase /umucyo-bar` stays
   untouched (audit M1 is fixed later).
8. **Tests:** expect 403/404 for `.git/config`, `.git/HEAD`, `README.md`, `CLAUDE.md`,
   `.env.example`, `.gitignore`, `composer.json`, `dev_router.php`. Plus all the A1
   "200" checks. `php -S localhost:8000 -t . dev_router.php` still works (the CLI server
   ignores `.htaccess`).
9. **Rollback:** remove the inserted block; `git diff .htaccess` must then be empty.
10. **Protected file affected:** **yes, `.htaccess`. Needs explicit approval.**

### B – CLI-only test and script protection (no protected file) — ✅ IMPLEMENTED 2026-11-27

**Result [V]:**
- 15 files guarded (the 12 `tests/*.php` + `scripts/demo_login.php`, `lint.php`,
  `verify-case-sensitive-paths.php`). The line
  `if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // S0 safety: command-line only`
  sits directly after `<?php`, or after `declare(strict_types=1);` in the two scripts that
  have it. CRLF is kept to match the working copy. `scripts/migrate.php` (already
  guarded) and `tests/Helpers/Tenant.php` (namespaced class file) were not changed.
- `git diff --numstat`: exactly +1/−0 in each of the 15 files.
- `php -l` passes on PHP 8.2.12 and 8.4.28 for all files except the pre-existing parse
  error in `tests/_test_head3.php` (now reported at line 67; S3 clean-up).
  `scripts/lint.php`: 125 OK + that 1 error. Path check passes.
- Proof under a web-like SAPI (`php-cgi` with CGI environment): `verify-case-sensitive-paths.php`
  and `lint.php` → `Status: 404 Not Found`, empty body. A control probe under the same
  setup runs (`RAN sapi=cgi-fcgi`). (A first `php-cgi -f` attempt was invalid,
  "No input file specified", and was discarded.) DB-writing tests were **not** executed
  in any mode.
- On the web, `tests/` and `scripts/` already return 403 on ports 80 and 8080 (A1).
- Rollback: delete the single added line in each file (`git diff` shows exactly those
  lines).

1. **Objective:** test and debug scripts can't run from a browser, even if a web rule is
   missing.
2. **Files to modify (16):** `tests/acceptance.php`, `tests/console_login_test.php`,
   `tests/cross_tenant_test.php` (rewritten in E), `tests/other_feature_test.php`,
   `tests/render.php`, `tests/_debug_tenant.php`, `tests/_debug_tenant2.php`,
   `tests/_test_head.php` … `_test_head5.php`, `scripts/demo_login.php`,
   `scripts/lint.php`, `scripts/verify-case-sensitive-paths.php`
   (`scripts/migrate.php` already has a guard).
3. **Current status:** tracked and unmodified. `tests/_test_head3.php` already has a
   parse error (lint fails); B doesn't change that (it is S3 clean-up).
4. **Exact change:** insert directly after the opening `<?php` (and after any
   `declare(strict_types=1);`):
   ```php
   if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }   // S0: CLI only
   ```
   `tests/render.php` re-invokes itself via `PHP_BINARY` (the CLI), so it is unaffected.
5. **Database impact:** none.
6. **Security impact:** defense in depth for C6. `acceptance.php` and the other tests can
   no longer be triggered over HTTP to write to the database.
7. **Risk:** very low. CLI behaviour is unchanged.
8. **Tests:** `php -l` on each file (except the already-broken `_test_head3.php`);
   `php scripts/lint.php` (expect the same single pre-existing error) and
   `php scripts/verify-case-sensitive-paths.php` (pass). No test that writes to the DB
   is run.
9. **Rollback:** remove the inserted line (or `git checkout` that single file, **only
   with approval**, since it discards changes); `git diff` shows exactly 1 line per file.
10. **Protected file affected:** **no**.

### C – Git line endings and migration checksums (no protected file) — ✅ IMPLEMENTED 2026-11-27

**Result [V]:**
- Created `.gitattributes` (`*.sql text eol=lf`). The 6 tracked `.sql` files were
  converted in place with `sed -i 's/\r$//'` (no `git checkout`). Before converting, the
  LF-normalized content was shown to equal the index blobs for all 6 files. The CRLF
  originals were copied to the session scratchpad.
- `git ls-files --eol` → `i/lf w/lf attr/text eol=lf` for all 6. `git diff` is empty.
- After the attribute change, Git kept a stale index stat cache (`git status` showed
  ` M`, and `git update-index --refresh` said "needs update"). Fixed with
  `git add --renormalize` on the 6 files: the index blob IDs are unchanged,
  `git diff --cached` is empty (nothing staged), and `update-index --refresh` now exits 0.
- `sha256sum` of both migrations **matches** `schema_migrations`. `scripts/migrate.php`
  was **not** run.

1. **Objective:** keep `.sql` files LF in every checkout, so `scripts/migrate.php`
   checksums match (audit H3).
2. **Files:** create `.gitattributes`. Convert the **working copy** of the 6 tracked
   `.sql` files from CRLF to LF.
3. **Current status [V]:** `git ls-files --eol` shows `i/lf w/crlf` for all 6 `.sql`
   files. `core.autocrlf=true`. The recorded checksums equal the LF content.
4. **Exact change:** `.gitattributes`:
   ```gitattributes
   # SQL migrations are checksummed by scripts/migrate.php: keep LF everywhere.
   *.sql text eol=lf
   ```
   Then convert the working files in place (`sed -i 's/\r$//'`) without `git checkout`,
   so other working-tree content is never overwritten.
5. **Database impact:** none. `migrate.php` is **not** run.
6. **Security impact:** neutral (integrity of the migration history).
7. **Risk:** very low. The index already stores LF, so `git diff` stays empty for the
   `.sql` files. Only `.gitattributes` shows as a new file.
8. **Tests:** `git ls-files --eol '*.sql'` → `i/lf w/lf attr/text eol=lf`; `git diff`
   empty for `database/`; `sha256sum` of both migrations = the values in
   `schema_migrations` (read-only `SELECT`).
9. **Rollback:** delete `.gitattributes`. The LF files are content-identical to the
   repository (no rollback needed).
10. **Protected file affected:** **no**.

### D – Full backup and isolated restoration drill (database access) — ✅ IMPLEMENTED 2026-11-27

**Result [V]:**
- **Backup:** `C:\umucyo-backups\2026-11-27_s0_bar_management_db.sql`, 124,838 bytes,
  taken at 13:56:08 from MariaDB 10.4.32 (port 3306) with `--single-transaction
  --routines --triggers --events --hex-blob --default-character-set=utf8mb4`, without
  `--databases`. mysqldump exit 0, 1.6 s.
- **Integrity:** trailer `-- Dump completed on 2026-11-27 13:56:08`; 31 `CREATE TABLE`;
  62 `FOREIGN KEY`; 0 `CREATE DATABASE`/`USE` lines. SHA-256
  `c05e4d83edf0b4674510a21af668408f972de1fc3309be2dc856f96b700151b7`, stored in
  `….sql.sha256`; `sha256sum -c` OK. The DB has no routines, triggers, events or views.
- **Restore drill:** new database `umucyo_restore_drill` (utf8mb4_unicode_ci) on the same
  server; import exit 0 in **3.5 s**. The real DB was never a target.
- **Comparison, real vs drill:** 31/31 tables, 62/62 FKs, 135/135 indexes, 308/308
  columns, column definitions identical; **`COUNT(*)` and `CHECKSUM TABLE` match for all
  31 tables** (1,136 rows each); 0 mismatches. (A first comparison run was invalid
  because of `\r` in table names; it was discarded and re-run correctly.)
- **Correction to earlier estimates:** exact counts show `cash_sessions` = **1** (an
  open session, organization 1, opening 0, since 2026-11-15) and `audit_logs` = 309.
  Earlier figures came from `TABLE_ROWS` estimates.
- `umucyo_restore_drill` is **kept** (dropping it needs owner approval). The backup
  folder is outside `htdocs`, so it is never web-served, and not in Git. Optional
  hardening (restricting folder access to the Windows user with `icacls`) was not done.

1. **Objective:** a verified, restorable full backup before any later DB change.
2. **Files:** the backup outside the web root: `C:\umucyo-backups\2026-11-27_s0_bar_management_db.sql`
   plus `.sha256` [R location: outside `htdocs`, never served or committed]. Results are
   logged in `PROJECT_STATUS.md`.
3. **Current status:** no backup exists (`database/backup/` holds only `.gitkeep`).
4. **Exact commands:**
   ```powershell
   New-Item -ItemType Directory -Force C:\umucyo-backups
   & C:\xampp\mysql\bin\mysqldump.exe -u root --single-transaction --routines --triggers --events --hex-blob --default-character-set=utf8mb4 --result-file=C:\umucyo-backups\2026-11-27_s0_bar_management_db.sql bar_management_db
   ```
   **No `--databases` flag**, so the dump contains no `CREATE DATABASE`/`USE` and can
   never be replayed into the real DB by accident. Then:
   - verify: size > 0; last line `-- Dump completed`; `CREATE TABLE` count = 31; SHA-256
     file written;
   - drill: `CREATE DATABASE umucyo_restore_drill CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`,
     then `mysql.exe -u root umucyo_restore_drill < <dump>` (the target DB is named
     explicitly);
   - compare with the real DB: table count (31), FK count (62), `COUNT(*)` per table,
     `CHECKSUM TABLE` per table. Record the elapsed time.
5. **Database impact:** the real DB is **read only** (consistent snapshot via
   `--single-transaction`). A **new** database `umucyo_restore_drill` is created. The
   real DB is never a restore target.
6. **Security impact:** the dump contains all data, including password hashes. It is
   stored outside `htdocs`, not in Git, and readable by the Windows user only (optionally
   `icacls` to restrict).
7. **Risk:** low. Disk use is a few MB [A]. The main risk is a mistyped target DB; that is
   mitigated by the dump having no `USE` statement and by the explicit target name.
8. **Tests:** the checks in item 4. All per-table counts and checksums must match.
9. **Rollback:** nothing changes in the real DB. The drill DB can be removed later with
   `DROP DATABASE umucyo_restore_drill;` **only with owner approval** (D-002).
10. **Protected file affected:** **no**.

### E – Reliable cross-tenant test (database access, isolated) — ✅ IMPLEMENTED 2026-11-27

**Result [V]:** `tests/cross_tenant_test.php` was rewritten. It runs on `umucyo_test`
(created from the verified S0-D backup), refuses any non-`*_test` DB (exit 2 tested with
the variable unset and with `bar_management_db`), and runs in one transaction that is
always rolled back (`@@in_transaction` checked).
- Two runs gave identical results: **14 PASS, 18 FAIL known (C1, C3, C4, C5), 5 FAIL
  new**, exit 1.
- `umucyo_test` and `bar_management_db` were identical before and after (31 tables,
  counts + checksums).
- **New findings (not in the audit):**
  - N1 `find_supplier()` and N2 `find_purchase()` bind 1 value to 2 placeholders, so they
    always throw `ArgumentCountError`;
  - N3 `search_sales()` and N4 `get_all_users()` are not tenant-scoped;
  - N5 `create_customer()` generates the code from a global sequence
    (`Duplicate entry 'CUS-0001'`), so a second organization can't create customers;
  - N6 `create_organization()`/`create_location()` always return 0.

  All of these are for S1.

1. **Objective:** an automated test that truthfully reports tenant isolation, run only
   on an isolated test DB.
2. **Files:** rewrite `tests/cross_tenant_test.php`; reuse `tests/Helpers/Tenant.php`.
3. **Current status [V]:** broken. It inserts into non-existent columns and tables
   (`sales.table_id/waiter_id/cashier_id`, `tables`, `users.role_name`), calls an
   undefined `$db_run` (`:154,164,241`), prints `DEBUG` (`:127`), uses tautological
   checks (`is_int`, `is_numeric`), and writes to whatever DB `.env` points to (the real
   one). Its residue: organization 2, 1 category, 1 customer (inventory F).
4. **Proposed design:**
   - **DB guard:** abort unless `DB_NAME` ends in `_test`. Run as
     `$env:DB_DATABASE='umucyo_test'; C:\xampp\php\php.exe tests\cross_tenant_test.php`
     (`app_env` reads environment variables first, `app/config/app.php:39-46`).
   - **Test DB:** `CREATE DATABASE umucyo_test`, loaded from the verified dump D.
   - **Isolation:** the whole test runs inside one transaction that is **always rolled
     back**, so no residue even in `umucyo_test`.
   - **Fixtures:** org A (= 1) and a fresh org B, each with a category, product + unit,
     customer, supplier, area/table and cash session. They are created through the
     **application's own functions**, with `$_SESSION['user']` set to an org-B user, so
     the real write paths are exercised.
   - **Assertions** (as an org-A user, through the application's functions, not raw
     SQL):
     - reads: `find_category`, `search_products`, `find_customer`, `find_sale`,
       supplier lists;
     - dashboard (`get_today_figures`, `get_stock_totals`), reports (`run_report` for
       each report);
     - tables (`get_areas`/list), `get_open_cash_session`, the debt list,
       `sync_snapshot`, backup table export scope;
     - writes: each insert path stores the session's `organization_id` (C1);
     - updates and toggles by id of an org-B row fail or affect 0 rows.
   - **Output:** PASS/FAIL per check and an exit code. **Expected today:** many FAILs
     that document audit C1–C4. These are recorded as known failures, to be turned green
     by S1. They are not hidden.
5. **Database impact:** creates the **new** DB `umucyo_test`. Writes only inside it and
   rolls back. The real DB is untouched.
6. **Security impact:** gives S1 a regression net for tenant isolation.
7. **Risk:** low. Guard plus rollback plus a separate DB. DDL-free (no implicit commits).
8. **Tests:** run the guard negative test (`DB_DATABASE=bar_management_db` → must abort
   before any query); run against `umucyo_test` twice (identical results, no residue:
   row counts before = after).
9. **Rollback:** restore the old file content from Git (**with approval**) or revert the
   edit. `umucyo_test` can be dropped only with approval.
10. **Protected file affected:** **no** (it *reads* `tenant_context.php`/`auth.php`
    functions only).

### F – Test-data inventory (done, read-only)

Classification recorded in `docs/migration/DATA_MIGRATION_AND_CLEANUP.md` §1.1:
- **Test residue from `tests/render.php` (2026-11-14):** 152 "Render Area" areas, 152
  `RT` tables, 152 open sessions, 152 draft orders and 152 draft items.
- **Real/seed (keep):** 2 areas, 10 tables.
- **Test fixture from `tests/Helpers/Tenant.php`:** organization 2 `te2`, with 1 category
  and 1 customer.

No stock or sales are affected. **Nothing modified. Deletion needs separate approval
(D-011).**

## 4. Recommended order

1. **A1** (first) – closes the live exposure of the logs, SQL seed and audit document.
   No DB, no protected file, instant rollback.
2. **D** – verified backup and isolated restore drill.
3. **C** – `.gitattributes` + LF working copy.
4. **B** – CLI guards.
5. **A2** – only after explicit approval (protected `.htaccess`). It closes `.git/` and
   the root files.
6. **E** – the cross-tenant test on `umucyo_test` (needs D's dump).

**S0 exit criteria:** exposure checks pass (A1 + A2); backup verified and drill matched;
`.sql` files LF with matching checksums; CLI guards in place; cross-tenant test runs
reliably on `umucyo_test` and reports its true result; protected files unchanged except
`.htaccess` if A2 is approved; no commit.
