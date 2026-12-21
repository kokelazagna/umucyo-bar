# Architecture documentation

System architecture, audits and architecture decision records (ADRs) for ServeGrid
(formerly Umucyo Bar BSSBMS). Rules: [CLAUDE.md](../../CLAUDE.md) §2–§3, §16, §18.

## Contents

| File | Status |
|---|---|
| [`SYSTEM_AUDIT_2026-11-27.md`](SYSTEM_AUDIT_2026-11-27.md) | Created. Mandatory read-only first audit; its roadmap awaits owner approval |
| [`TARGET_ARCHITECTURE.md`](TARGET_ARCHITECTURE.md) | Proposal: stack, layers, coexistence |
| [`LARAVEL_PROJECT_STRUCTURE.md`](LARAVEL_PROJECT_STRUCTURE.md) | Proposal: `platform/` tree and conventions |
| [`SECURITY_ARCHITECTURE.md`](SECURITY_ARCHITECTURE.md) | Proposal: controls, backup policy |
| [`TENANCY_ARCHITECTURE.md`](TENANCY_ARCHITECTURE.md) | Proposal: tenant context, membership, coverage |
| [`BUSINESS_LOGIC_CATALOG.md`](BUSINESS_LOGIC_CATALOG.md) | Verified inventory of legacy workflows and reports |
| `ADR-NNN-<topic>.md` | None yet. One file per significant decision (context, options, decision, consequences, date, approved by) |

## Known facts (verified 2026-11-27, re-verify during the audit)

- Legacy: functions-only PHP MVC behind `route.php`. PHP 8.2.12 and MariaDB 10.4.32 locally.
- Database `bar_management_db`: 31 InnoDB tables, 62 foreign keys, 22 tables with
  `organization_id`. Both `20261115_*` migrations are applied.
- Approved target: Laravel 13 (subject to compatibility), PHP 8.3+, Eloquent, Blade,
  gradual migration (see [../migration/](../migration/README.md)).

Every document separates **verified facts**, **assumptions** and **unknowns**.
