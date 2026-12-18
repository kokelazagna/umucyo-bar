# Deployment Plan

**Status: Proposal (2026-11-27). Nothing deployed.** Step-by-step server setup for F8 option B: `SERVER_SETUP_GUIDE.md` (2026-12-18). Production steps are performed by
the owner/operator after approval.

## 1. Target [R]

One VPS running **Ubuntu 24.04 LTS** (2 vCPU, 2–4 GB RAM, 50 GB SSD) with Nginx,
PHP-FPM 8.4 (Ondřej Surý PPA) with OPcache, MariaDB 10.11, Let's Encrypt (certbot),
UFW (22, 80, 443), SSH keys only and unattended-upgrades. No Redis, queue workers or
containers at launch: Laravel `database` session/cache/queue drivers, and the queue is
processed by `schedule:run` (`queue:work --stop-when-empty`).

**Cost [A estimate]:** VPS USD 6–24/month, backup object storage USD 1–5/month,
domain USD 10–20/year. Total about USD 8–30/month.

## 2. Coexistence routing (during migration)

Laravel is the web root. Legacy module paths (singular names, e.g. `/product`, `/pos`)
are sent to the legacy `route.php` through an **explicit allow-list**. Laravel uses
plural, non-colliding paths (e.g. `/products`). When a module is switched, its name is
removed from the list and its legacy path redirects to the Laravel path. The legacy
source tree is never a web root, so `app/`, `database/`, `scripts/`, `storage/` and
`tests/` are unreachable (audit C6).

```nginx
server {
  server_name app.example.com;                         # placeholder
  root /srv/umucyo/current/platform/public;            # Laravel public dir only
  index index.php;

  location ~ /\.(?!well-known) { deny all; }

  # Legacy modules NOT yet migrated (remove a name when its module switches).
  location ~ ^/((?:dashboard|auth|category|product|supplier|purchase|pos|sale|table|settings|cash|customer|debt|expense|stock|report|backup|user|sync)(?:/.*)?)$ {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME /srv/umucyo/current/route.php;
    fastcgi_param QUERY_STRING    url=$1&$args;
    fastcgi_pass unix:/run/php/php8.4-fpm.sock;
  }
  # Legacy static assets, and the legacy service worker until L8 switches offline sync
  location ^~ /public/assets/ { root /srv/umucyo/current; }
  location = /sw.js                 { root /srv/umucyo/current/public; add_header Cache-Control "no-cache"; }
  location = /manifest.webmanifest  { root /srv/umucyo/current/public; }

  # Laravel
  location / { try_files $uri $uri/ /index.php?$query_string; }
  location ~ \.php$ {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
    fastcgi_pass unix:/run/php/php8.4-fpm.sock;
  }
}
```

This is a sketch; validate it locally (Docker) before use. **[A]** Legacy `base_url()`/
`url()` (`app/Helpers/app_helper.php`) must generate root-relative links under this
setup. Verify this, and remove the hard-coded `RewriteBase /umucyo-bar` (audit M1),
during S0/L0.

## 3. Release procedure

1. Pre-deploy: CI green, the owner has approved the release, a **fresh DB backup is
   verified**.
2. Upload or `git checkout` the tag into `/srv/umucyo/releases/<ts>`. Then
   `composer install --no-dev -o`, `npm ci && npm run build` (or prebuilt assets),
   link shared `.env` and `storage`.
3. `php artisan migrate --force` (additive only, reviewed), `config:cache`,
   `route:cache`, `view:cache`.
4. Switch the `current` symlink and reload PHP-FPM. Bump the service worker version.
5. Post-deploy checks: HTTPS, login per role, a POS sale and cash close on a test
   organization, offline sale syncs once, `/.env` and `/tests/` → 403/404, `/health`
   OK, logs clean.
6. Rollback: `ROLLBACK_PLAN.md` (symlink back; restore only if a migration is
   incompatible).

## 4. Scheduled tasks (cron)

`* * * * * php artisan schedule:run`, which runs: nightly encrypted backup
(`mysqldump --single-transaction` + `storage/app`, `age`/`gpg`, uploaded off-server;
retention 7 daily / 4 weekly / 3 monthly); a weekly restore-verification job into a
scratch DB; log pruning; the reconciliation checks (next release).

## 5. Monitoring

A free uptime monitor on `/health`; disk and backup-age alerts by e-mail; Laravel logs
via logrotate; MariaDB slow-query log at 1 s.

## 6. Secrets

`.env` on the server only (mode 640, owner deploy user). A dedicated DB user with
privileges on `bar_management_db` only. `APP_KEY` generated on the server. Never
committed.

## 7. Time zone (B9 P-043, 2026-12-07)

Source: `docs/reports/B9_REPORTS_DASHBOARD_DESIGN_REPORT.md` §7. **Documentation only:** nothing
here is applied in development or B9. The owner applies it at deployment, under the
deployment approval.

**Why [V]:** the legacy app never sets the database session time zone, so `NOW()`,
`CURDATE()` and the `DATETIME` defaults follow the MariaDB server zone. Laravel sets
`+02:00` on every connection. Kigali is UTC+2 all year (no daylight saving), so a fixed
`+02:00` is exact. On a server left in UTC, legacy would write `sales.sale_date` and the
other `DATETIME` columns two hours early while Laravel writes Kigali time, and daily reports
would split days at 02:00.

**Settings [P]**
1. MariaDB `[mysqld]`: `default_time_zone = '+02:00'` (covers the legacy app without a code
   change).
2. Server OS time zone `Africa/Kigali` (cron, logs and backup file names).
3. Laravel keeps `DB_TIMEZONE=+02:00` and `APP_TIMEZONE=Africa/Kigali` (the defaults).
4. Fallback only if the server setting cannot be controlled: `SET time_zone = '+02:00'`
   right after the legacy connection opens (`app/config/connection.php`). This is a legacy
   code change and needs its own approval.

**Database move:** `mysqldump` keeps `TIMESTAMP` values correct (`--tz-utc`). `DATETIME`
values are copied as Kigali wall time and stay correct only with setting 1.

**Pre-deployment checklist item:** setting 1 is in the server configuration before the
database is restored.

**Verification after deployment**
- `SELECT @@global.time_zone, @@session.time_zone, NOW(), UTC_TIMESTAMP();` shows `+02:00`
  and NOW = UTC + 2 hours.
- Legacy `date('c')` and Laravel `now()` show the same hour.
- On a copy: one test sale through each app; both `sale_date` values show the same hour.
- The daily sales report around midnight puts each sale on the right day.
