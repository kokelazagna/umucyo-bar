# Target Architecture – Umucyo Bar SaaS on Laravel

**Status: Proposal (2026-11-27) – awaiting owner approval.** Nothing is installed.
Labels: **[V]** verified fact · **[R]** recommendation · **[A]** assumption.

## 1. Goals

A secure, financially exact, multi-tenant, offline-capable hospitality SaaS that keeps
every existing business behaviour (`BUSINESS_LOGIC_CATALOG.md`). It runs on one
affordable Linux server and is maintainable by a small team.

**Non-goals:** a big-bang rewrite, an SPA, microservices, Kubernetes, Redis at launch,
billing or paid integrations without approval.

## 2. Technology stack [R]

| Layer | Choice | Why |
|---|---|---|
| Framework | **Laravel 13.x** | The only line still receiving bug fixes (to Q3 2027, security to 2028-03-17) [V laravel.com/docs/13.x/releases] |
| Runtime | **PHP 8.4** (8.3–8.5 supported) [V] | Stable, supported by XAMPP 8.4.28 and Ubuntu |
| Database | **MariaDB 10.11 LTS** (the existing schema adopted) | Bundled with current XAMPP [V]; Laravel supports MariaDB 10.3+ [V]; 10.4 is end of life |
| ORM | Eloquent with explicit `$table`, `$fillable`, decimal casts | Adopts the existing column names |
| Views | Blade layouts + anonymous/class components | Server-rendered, fast, no SPA |
| Front end | Vanilla JS + CSS custom properties (design tokens), bundled by **Vite** | Lightweight; the design system already exists in `docs/design/` |
| Offline | The existing service worker + IndexedDB, ported to `resources/js/offline` | Keeps the proven idempotent sync |
| Sessions/cache/queue | `database` drivers | No Redis needed on one server |
| Tests | PHPUnit (Laravel default) + Playwright | No extra framework |
| Logging | Laravel `daily` channel, JSON formatter, `request_id` context | Replaces `app_log()` |

## 3. Layered design [R]

```
HTTP request
  → Middleware: auth · EnsureActiveMembership · SetTenantContext · throttle · CSRF
  → Controller (thin: authorize, validate, call an Action, return a view/JSON)
      → FormRequest (validation; mirrors app/validators/*)
      → Policy / Gate (role + tenant ownership)
      → Action (one business workflow, one DB::transaction, lockForUpdate)
          → Services (StockLedger, CostingService, CashLedger, AuditLogger, Money)
          → Eloquent models (BelongsToOrganization trait + OrganizationScope)
  → Blade view + components   |   JSON (sync API)
```

| Legacy layer [V] | Laravel equivalent [R] |
|---|---|
| `route.php` + `$allowedModules` | `routes/web.php`, `routes/sync.php`, route groups per module |
| `app/Middleware/auth.php` | Laravel auth + `EnsureActiveMembership`, `SetTenantContext` |
| `app/Controllers/*_controller.php` | `app/Http/Controllers/<Module>/*Controller` |
| `app/validators/*` | `app/Http/Requests/<Module>/*Request` |
| `app/Services/*` (workflows) | `app/Actions/<Module>/*` + shared `app/Services/*` |
| `app/Models/*` (SQL functions) | Eloquent models + query scopes |
| `app/Views/*` | `resources/views/<module>/*`, `components/ui/*` |
| `tenant_context.php` | `app/Support/Tenancy/TenantContext` + scope + middleware |
| `app_log()` | Laravel logging channels |

**Events/listeners** only where they add decoupling (e.g. `SaleCompleted` →
low-stock check, audit). **Jobs** only for slow work (large exports, backup
verification), on the database queue run by cron.

## 4. Coexistence with the legacy app [R]

- The Laravel app lives in `platform/` in this repository. The legacy app stays at the
  root as the fallback.
- One database is shared. **For each workflow there is exactly one authoritative
  writer**, switched per module by routing (see `docs/migration/LARAVEL_MIGRATION_PLAN.md`).
- Laravel (`platform/public`) is the web root. The web server sends an explicit
  allow-list of **not-yet-migrated legacy module paths** (singular names such as
  `/product`, `/pos`) to the legacy `route.php`. Laravel serves plural paths (`/products`).
  Switching a module means removing its name from the list (plus a redirect). Rollback
  means adding it back. The legacy tree is never a web root
  (`docs/operations/DEPLOYMENT_PLAN.md` §2).
- Authentication: Laravel owns login after L0. A signed handoff lets legacy pages trust
  the Laravel login (proposal P-005).

## 5. Quality attributes

| Attribute | How |
|---|---|
| Correctness | Parity tests against the legacy implementation for every workflow |
| Security | Defense-in-depth tenancy (`TENANCY_ARCHITECTURE.md`), `SECURITY_ARCHITECTURE.md` |
| Performance | Eager loading, indexes, pagination, OPcache, `route:cache`/`config:cache`/`view:cache` |
| Operability | Health endpoint, structured logs, backup monitoring, one-command deploy |
| Cost | One VPS with database drivers; about USD 8–30/month [A estimate] |
