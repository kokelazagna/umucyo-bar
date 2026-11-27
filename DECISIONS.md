# Decisions – Umucyo Bar BSSBMS

Recorded decisions (**D-**) are binding until changed by the owner. Proposals (**P-**)
await owner approval; nothing marked P may be implemented before it is approved. Each
entry has a date and a source. P-001…P-013 were approved on 2026-11-27 (D-009) and keep
their IDs for traceability. New proposals start at P-014.

## Recorded decisions

| ID | Date | Decision | Source |
|---|---|---|---|
| D-001 | 2026-11-27 | Target architecture: Laravel + Eloquent + Blade, reached by a **gradual, feature-by-feature migration**; the legacy PHP app stays the source of truth and fallback until each feature is verified | Owner instructions; `CLAUDE.md` §3–4 |
| D-002 | 2026-11-27 | The existing MySQL/MariaDB data must be preserved; no destructive DB operations without approval and a verified backup | `CLAUDE.md` §6 |
| D-003 | 2026-11-27 | Premium SaaS design is mandatory; the design direction (violet `#6a4ae6`/`#7b5cf5`, self-hosted Inter, 14 px base, grouped collapsible sidebar + top bar, full dark theme with light default, retire the template look) is **approved** | `docs/design/DESIGN_SYSTEM.md` §6 |
| D-004 | 2026-11-27 | Work happens on dedicated branches; the current branch is `phase-3-saas-modernization` (from `master` @ `5bdf5ce`) | `CLAUDE.md` §5 |
| D-005 | 2026-11-27 | The six files changed in `5bdf5ce` are protected and must not be reverted | `CLAUDE.md` §5 |
| D-006 | 2026-11-27 | Commit, push and deploy only on explicit owner request | `CLAUDE.md` §5, §17 |
| D-007 | 2026-11-27 | The mandatory read-only audit is complete; findings in `docs/architecture/SYSTEM_AUDIT_2026-11-27.md` | Audit |
| D-008 | 2026-11-27 | No subscription billing, payment processing or paid integrations without product approval | Owner instructions |

| D-009 | 2026-11-27 | Phase 2 proposals P-001…P-013 approved by the owner ("Approve all as proposed"). **The owner's clarifications D-010…D-014 take precedence where they differ** | Owner, chat 2026-11-27 |
| D-010 | 2026-11-27 | **Only `SUPER_ADMIN` may perform full platform database backups and restores.** Organization owners may not (refines P-007; replaces the earlier `is_platform_admin` wording) | Owner, S0 review |
| D-011 | 2026-11-27 | Existing test data must be **inspected and classified before any deletion**. Deletion itself needs separate approval (refines P-008) | Owner, S0 review |
| D-012 | 2026-11-27 | **Windows XAMPP remains the preferred development environment** (consistent with P-002) | Owner, S0 review |
| D-013 | 2026-11-27 | **Usernames must be globally unique** (consistent with P-009) | Owner, S0 review |
| D-018 | 2026-11-27 | **S1 (tenant correctness) approved** by the owner ("continue fixing"): fix the C1/C3/C4 tenant defects and the new findings N1–N6 in the legacy app. This includes the minimal changes needed in the protected files `app/Models/stock_model.php` (organization on inserts, scoped adjustment search and stock lock), `app/Models/user_model.php` (organization on insert, and **as implemented** also scoped user list/page, owner count, update and status change, so one organization cannot list or change another's staff), `app/Middleware/auth.php` (organization check at login, H4; M6 default) and `app/Helpers/tenant_context.php` (N6). `dev_router.php` was **not** changed. No schema change (that is S2). Backup restore (C5) stays as it is until its redesign. *Scope note added 2026-11-27 after implementation, for transparency.* | Owner, chat |
| D-017 | 2026-11-27 | **S0-A2 approved:** the protected root `.htaccess` may receive the S0 deny block (`.git`/dotfiles/`*.md`/`composer.*`/`dev_router.php`). Only that block; any other change to protected files still needs approval | Owner, chat ("Approve A2") |
| D-016 | 2026-11-27 | **Local development only:** the new MariaDB 10.11 (`C:\xamp84`, port 3307) keeps user `root` with an **empty password**, which is acceptable because it listens on `127.0.0.1` only. Laravel's local `.env` uses `root` with an empty password. **Never in production or staging**, which use a dedicated least-privilege user with a strong password (`docs/operations/DEPLOYMENT_PLAN.md` §6) | Owner, chat 2026-11-27 |
| D-015 | 2026-11-27 | The S0 Safety plan (`docs/migration/S0_SAFETY_PLAN.md`) has been reviewed and **approved** by the owner; implementation is not yet started. A2 still needs explicit approval because it changes the protected `.htaccess` | Owner, environment-prep message |
| D-014 | 2026-11-27 | **Strict SQL mode may be enabled only after a compatibility review and explicit owner approval** (supersedes P-010's "enable after migration 003") | Owner, S0 review |

## Phase 2 blueprint decisions (approved 2026-11-27 under D-009)

| ID | Decision | Approved content | Details |
|---|---|---|---|
| P-001 | Platform versions | **Laravel 13.x, PHP 8.4, MariaDB 10.11 LTS** (Laravel 12 rejected: security-only until 2027-02-24) | `docs/operations/ENVIRONMENT_REQUIREMENTS.md` |
| P-002 | Dev environment | **XAMPP 8.4.28 installed side by side** (`C:\xampp84`) with `intl` enabled; DB moved by verified dump → restore; Docker optional for Linux-parity checks; Laragon not used | same |
| P-003 | Stabilize legacy first | Run **S0** (web exposure, CLI guards, `.gitattributes`, backup drill, fix the cross-tenant test), **S1** (tenant writes and scoping) and **S2** (migration 003) on the legacy app before Laravel. This touches legacy code, including protected files | `docs/migration/LARAVEL_MIGRATION_PLAN.md` |
| P-004 | Placement & routing | Laravel in `platform/`; Laravel public dir as the web root; an explicit allow-list routes unmigrated legacy modules to `route.php`; Laravel uses plural paths | `docs/operations/DEPLOYMENT_PLAN.md` §2 |
| P-005 | Auth during coexistence | Laravel owns login from L0; the legacy app accepts a short-lived HMAC-signed handoff (small change to protected `auth.php`). Alternative: separate logins during a pilot | `docs/architecture/SECURITY_ARCHITECTURE.md` |
| P-006 | Membership model | Additive `organization_user` table (organization, user, role, status) + organization switcher; `users.organization_id` kept as the default organization | `docs/architecture/TENANCY_ARCHITECTURE.md` |
| P-007 | Backup/restore policy | No full-DB restore in the web UI; full backup/restore are platform operations **restricted to `SUPER_ADMIN` (D-010)**; per-organization read-only export for owners | `SECURITY_ARCHITECTURE.md` §3 |
| P-008 | Test data | List, then delete (after a backup) the test residue (≈154 areas, 162 tables, 152 sessions/orders) and decide whether organization 2 `te2` is test data | `docs/migration/DATA_MIGRATION_AND_CLEANUP.md` |
| P-009 | Identity uniqueness | Usernames and e-mails stay **globally unique** (one login, many memberships); business keys become organization-scoped | `TENANCY_ARCHITECTURE.md` §5 |
| P-010 | SQL strict mode | **Superseded by D-014:** a compatibility review after migration 003, then enable only with explicit owner approval | `docs/migration/DATABASE_ADOPTION_PLAN.md` §6 |
| P-011 | Front-end tooling | Vite + vanilla JS + token-based CSS; **no Tailwind/SPA**; Playwright (+ axe-core) as dev dependencies | `docs/architecture/TARGET_ARCHITECTURE.md` |
| P-012 | Product scope | Gap-analysis priorities (Essential / Next / Future) | `docs/design/SAAS_PRODUCT_DIRECTION.md` §5 |
| P-013 | Migration order | S0 → S1 → S2 → E → L0 … L10 (offline sync last), about 62–99 developer-days | `LARAVEL_MIGRATION_PLAN.md` §2 |
