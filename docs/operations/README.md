# Operations documentation

Deployment, hosting, backups, restore, rollback and monitoring for ServeGrid (formerly Umucyo Bar BSSBMS).
Rules: [CLAUDE.md](../../CLAUDE.md) §15 and §17. Procedure: the `/deployment` skill.

**Status: nothing deployed from this repository's tooling.** Production steps are always
performed and approved by the owner.

## Blueprint (2026-11-27, proposals awaiting approval)

- [ENVIRONMENT_REQUIREMENTS.md](ENVIRONMENT_REQUIREMENTS.md): verified environment, XAMPP/Laragon/Docker comparison
- [DEPLOYMENT_PLAN.md](DEPLOYMENT_PLAN.md): single VPS, coexistence routing, releases, backups
- [TESTING_STRATEGY.md](TESTING_STRATEGY.md): test layers, parity harness, CI

## Planned contents (earlier outline)

| File | Purpose |
|---|---|
| `HOSTING_PLAN.md` | Single Linux server (Nginx, PHP-FPM, MySQL/MariaDB, HTTPS, cron) and a monthly cost estimate |
| `DEPLOY_RUNBOOK.md` | Release steps, pre-deploy backup, post-deploy verification |
| `BACKUP_RESTORE.md` | Nightly encrypted off-server backups, retention, monthly restore test |
| `ROLLBACK.md` | Release and database rollback, legacy ↔ Laravel routing fallback |
| `MONITORING.md` | Logs, uptime, disk/backup alerts |
| `config/` | Proposed Nginx/PHP-FPM/cron examples (no secrets) |

Secrets are never written here. Only environment variable **names** are documented.
