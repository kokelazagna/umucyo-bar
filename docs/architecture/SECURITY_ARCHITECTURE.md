# Security Architecture

**Status: Proposal (2026-11-27); B3 implemented on the copies 2026-12-04** (membership, tenant middleware, role matrix, dedicated SUPER_ADMIN guard; see `docs/reports/B3_IDENTITY_TENANCY_REPORT.md`, P-017 supersedes `is_platform_admin`). Labels: [V] verified · [R] recommendation · [A] assumption.
Tenancy details: `TENANCY_ARCHITECTURE.md`.

## 1. Current state (from the audit, re-verified)

| Control | Legacy today |
|---|---|
| SQL injection | Prepared statements via `executeQuery` [V `php_helper.php:63`] |
| CSRF | Verified on every POST [V `route.php:88`]; `auth/logout` works by GET [V] |
| Session | `httponly`, `SameSite=Lax`, no `secure` flag, inactivity timeout, regenerated at login [V `auth.php:12-35,92`] |
| Passwords | `password_hash`/`password_verify` [V `auth.php:88`] |
| Brute force | No throttling [V] |
| Authorization | `require_role` in every controller [V]; owner = all |
| Tenancy | Partial: writes and reports are unscoped (audit C1–C4) [V] |
| Exposure | `tests/`, `scripts/`, `database/`, `storage/` web-reachable (audit C6) [V] |
| Backup | Whole-database download and restore by the owner (audit C5) [V] |

## 2. Target controls [R]

| Area | Control |
|---|---|
| Web root | Nginx root = `platform/public` (and a legacy-only allow-list during coexistence). Deny dotfiles, `app/`, `database/`, `scripts/`, `storage/`, `tests/`, `vendor/` |
| Authentication | Laravel session guard with bcrypt/argon2id (rehash on login keeps legacy hashes valid); `RateLimiter` 5 attempts/min per username+IP; generic error messages; audit login/logout/failure **with organization** |
| Sessions | `database` driver; `secure`, `httponly`, `SameSite=Lax`; regenerate on login and organization switch; idle timeout = `APP_SESSION_LIFETIME` |
| CSRF | Laravel `VerifyCsrfToken` on web and sync routes; logout is POST only |
| Authorization | Gates per role ability + Policies per model (ownership = same organization **and** role). Hidden UI is never authorization |
| Roles | `owner`, `manager`, `cashier`, `stock_manager`, held **per membership**; a platform-level `SUPER_ADMIN` (not an organization role) for platform operations only, including full DB backup/restore (D-010) |
| Validation | FormRequests and server-side money/quantity rules; `organization_id` is never fillable from input |
| Mass assignment | `$fillable` only; `organization_id` set by the trait |
| Output | Blade `{{ }}` escaping; CSP header (self + nonce), `X-Content-Type-Options`, `Referrer-Policy`, `frame-ancestors 'none'`, HSTS in production |
| Files | Exports streamed, not stored publicly; uploads (restore) are not in the web UI (P-007) |
| Secrets | `.env` only on the server (mode 640); never in Git or logs; `APP_KEY` rotation documented |
| Logging | JSON logs with `request_id`, `user_id`, `organization_id`; no passwords/tokens; security events at `warning` |
| Errors | Central handler: user-friendly pages, no stack traces when `APP_DEBUG=false` |
| Dependencies | Only the Laravel defaults plus approved packages; `composer audit` in CI |
| Offline | No credentials in IndexedDB; the server re-validates everything; idempotency keys (`offline-pwa`) |

## 3. Backup and restore policy (D-010, P-007 – approved)

- **Only `SUPER_ADMIN` may perform full platform database backups and restores.** There
  is no full-database restore from the organization web UI. Full backups and restores are
  platform operations (`mysqldump` cron, encrypted, off-server), following
  `docs/operations/DEPLOYMENT_PLAN.md`.
- Organization owners get a **read-only per-organization export** (XLSX/CSV of their
  data), scoped by the tenant context.
- Per-organization *import/restore* is a future feature that needs its own design and
  approval.
- Until approved, the legacy `backup/restore` remains owner-only. Audit C5 recommends
  disabling it once a second real organization exists.

## 4. Security tests (minimum)

Login throttling; CSRF rejection; role matrix per route; cross-tenant read, update,
cancel, pay, export and sync for every model (`Tenancy/` suite); mass-assignment attempts
on `organization_id`; exposed-path checks (`/.env`, `/tests/`, `/database/` → 404/403);
security headers present.
