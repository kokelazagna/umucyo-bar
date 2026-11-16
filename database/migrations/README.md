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
