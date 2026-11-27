---
name: deployment
description: Prepare an affordable, safe production deployment of Umucyo Bar BSSBMS on one Linux server – Nginx, PHP-FPM (8.3+ for Laravel), MySQL/MariaDB, HTTPS, cron/scheduler, encrypted off-server backups, secrets, logging, restore, rollback, verification and production approval. Use when asked to plan hosting, estimate cost, write server configs or runbooks, or check deployment readiness. It prepares plans only; it never executes a production deployment.
---

# Deployment preparation (no execution)

## Purpose

Give the owner a cheap, reliable and recoverable production setup, plus the runbooks to
deploy, restore and roll back safely.

## When to use

- Hosting and cost planning, server configuration, readiness checks.
- Writing runbooks in `docs/operations/` (deploy, backup/restore, rollback, monitoring).

## Workflow

1. **Readiness check** (read-only): lint, path checks (Linux is case-sensitive) and the
   tests from `testing-qa` pass. `APP_ENV=production`, `APP_DEBUG=false`. Debug scripts
   are not web-reachable. Default seed passwords are changed.
2. **Server (single Linux VPS, e.g. Ubuntu LTS)**: Nginx + PHP-FPM 8.3+ (with the
   extensions mysqli/pdo_mysql, mbstring, zip, intl, opcache) + a supported
   MySQL/MariaDB version, all on one host. Add a firewall (SSH, 80, 443), SSH key-only
   access and unattended security updates.
3. **Web config** (proposed files in `docs/operations/`): the document root is restricted
   (Laravel `public/`; for legacy, deny `.env`, `app/`, `database/`, `scripts/`,
   `storage/`, `tests/`, `.git/`). Front controller routing. `sw.js` served from the app
   root with `Cache-Control: no-cache`. HTTPS via Let's Encrypt, redirect, HSTS,
   `X-Content-Type-Options`, `Referrer-Policy`, a frame/CSP policy, gzip, and an upload
   limit for restore.
4. **PHP**: `display_errors=Off`, `log_errors=On`, `expose_php=Off`, OPcache,
   `session.cookie_secure=1`, `httponly`, `samesite=Lax`, timezone `Africa/Kigali`.
5. **Secrets**: `.env` created on the server (never in Git), mode 640, owned by the
   deploy user. A dedicated DB user with least privilege (no root, no remote root).
   Rotate any secret that has ever been exposed.
6. **Cron**: the Laravel scheduler (`* * * * * php artisan schedule:run`) once Laravel is
   live, plus the nightly backup job and logrotate.
7. **Backups**: nightly `mysqldump --single-transaction` + `storage/` uploads, encrypted
   (e.g. `age`/`gpg`), copied **off-server** (low-cost object storage), with retention
   of 7 daily, 4 weekly and 3 monthly. Do a monthly restore test into a scratch database.
8. **Release and rollback**: release directories (`releases/<timestamp>` + a `current`
   symlink) or a Git tag checkout. Back up before migrating. Rollback means switching
   the symlink back, and restoring the DB only if a migration was not backward
   compatible. Bump the `sw.js` VERSION per release.
9. **Post-deploy verification**: HTTPS valid; login for each role; on a test
   organization, a POS sale, open/close of a cash session and a purchase confirmation;
   an offline sale syncs once; `/.env` and `/app/` return 403/404; logs are clean; the
   backup job ran.
10. **Cost**: give a monthly estimate (VPS + backup storage + domain) as a range and
    label it as an estimate.

## Project-specific requirements

- Single server first. Scale (separate DB, CDN, queues) only when measurements justify it.
- During the gradual migration, the routing between the legacy app and Laravel is part
  of the server config and of the rollback plan.

## Safety restrictions

- Never deploy, SSH to, upload to or run commands on production or shared servers.
  Never run production migrations or restores. The owner performs and approves each
  production step.
- Never place real secrets in the repo, chat or example files.
- No commit/push/tag unless the owner asks.

## Verification

- The readiness checklist is completed with evidence. The configs are syntax-checked
  locally where possible (e.g. `nginx -t` in a local container, only if the owner
  approves the tooling).
- Every runbook includes restore and rollback steps.

## Deliverables

- A readiness report, proposed configs, environment variable names (no values), and
  backup/restore, rollback and post-deploy runbooks in `docs/operations/`, plus a cost
  estimate.
- An explicit statement that nothing was deployed.
