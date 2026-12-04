# Database migrations

Create one immutable SQL file per schema change using this format:

`YYYYMMDD_NNN_short_description.sql`

Run pending migrations with:

```powershell
C:\xampp\php\php.exe scripts\migrate.php
```

The runner records applied files and their SHA-256 checksums in `schema_migrations`.
Never edit a migration after it has been applied; create a new one instead.

## Design

* Every business table is owned by an organization. The `organization_id`
  column is `NOT NULL` and carries a foreign key to `organizations(id)`.
* Backfills always assign existing rows to the default organization (id `1`).
* Uniqueness constraints are organization-scoped (`UNIQUE KEY uq_xxx_org
  (organization_id, ...)`). The legacy global unique keys are kept, so a
  brand-new installation cannot accidentally place two organizations in the
  same key space.
* Migration checksums are verified on re-run so a double apply is detected.
  `.gitattributes` keeps `*.sql` files LF, so the checksums match on Windows checkouts.

## Applied migrations (verified 2026-11-27)

| File | Status |
|---|---|
| `20261115_001_multitenancy_foundation.sql` | Applied 2026-11-15. Added `organization_id` (nullable, no FK) to 14 tables and NOT NULL + FK only on `users` |
| `20261115_002_multitenancy_aggregates.sql` | Recorded as applied 2026-11-16, but **only partially effective**: its §4 scoped unique keys never existed (`code` vs `supplier_code`). Superseded by 003; not edited |
| `20261127_003_tenant_constraints.sql` | **Applied 2026-11-27** (D-023) after a rehearsal (`docs/reports/B0_PREREQUISITES_REPORT.md`). 13 business tables NOT NULL + index + FK; `audit_logs` index + FK (nullable by design); 17 derivable audit rows backfilled; 11 organization-scoped unique keys |

**Not in this folder on purpose** (the runner applies every `.sql` file here):
`database/migrations_pending/003_precheck.sql` (read-only checks) and
`database/migrations_pending/20261127_003_tenant_constraints.rollback.sql`
(structural rollback). Run those by hand, only when needed.

**Backups around 003:** `C:\umucyo-backups\2026-11-27_apply003_pre_bar_management_db.sql`
(before) and `…_post_…` (after), each with a `.sha256`.

**Status of the design bullets above:** after 003, every business table except
`audit_logs` is NOT NULL + FK. Scoped unique keys exist next to the global ones, which
are removed by a later migration 004 once codes are generated per organization.
