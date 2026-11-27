# Laravel migration documentation

The plan, status and evidence for the gradual migration from functions-only PHP to
Laravel 13 + Eloquent + Blade. Rules: [CLAUDE.md](../../CLAUDE.md) §3–§4. Procedure:
the `/laravel-migration` skill.

**Status: not started.** It needs the read-only system audit and owner approval first.

## Blueprint (2026-11-27, proposals awaiting approval)

- [LARAVEL_MIGRATION_PLAN.md](LARAVEL_MIGRATION_PLAN.md): stages S0–S2, E, L0–L10
- [DATABASE_ADOPTION_PLAN.md](DATABASE_ADOPTION_PLAN.md): table → model map, audit issues, migration 003, baseline
- [FEATURE_PARITY_MATRIX.md](FEATURE_PARITY_MATRIX.md): per-feature status and single writer
- [DATA_MIGRATION_AND_CLEANUP.md](DATA_MIGRATION_AND_CLEANUP.md): test residue, backfills, DB version move
- [ROLLBACK_PLAN.md](ROLLBACK_PLAN.md): rollback per stage

## Planned contents (earlier outline)

| File | Purpose |
|---|---|
| `MIGRATION_PLAN.md` | Feature order, routing strategy (legacy ↔ Laravel), auth bridge, database baseline, rollback |
| `PLATFORM_PREREQUISITES.md` | PHP 8.3+ and the DB version decision (local PHP 8.2.12 and MariaDB 10.4 are below or at the edge of the target) |
| `features/<module>.md` | Per module: legacy inventory, Laravel design, parity tests and results, switch date, rollback, status |

## Feature status

| Module | Status |
|---|---|
| All modules | Legacy (authoritative) |

Status values: `legacy` → `planned` → `in progress` → `parity verified` →
`switched (legacy fallback kept)` → `legacy removed` (owner approval only).
