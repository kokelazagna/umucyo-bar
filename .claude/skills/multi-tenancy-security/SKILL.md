---
name: multi-tenancy-security
description: Enforce and review organization-level isolation in Umucyo Bar BSSBMS – trusted server-side organization context, active membership, authorization, tenant-scoped queries and relationships, and cross-tenant tests – across routes, reports, exports, backups, jobs and offline sync, in the legacy PHP app and in Laravel. Use when touching auth/session code, any query on a tenant-owned table, reports/exports/backups, sync, scheduled jobs, or when checking for cross-tenant data leaks.
---

# Multi-tenancy security

## Purpose

Guarantee that a user can only ever see or change data of the organization they are an
active member of.

## When to use

- Any change to models, services or controllers that touch tenant-owned tables.
- Auth, session, role or organization-switching changes.
- Reports, XLSX exports, backups/restores, `sync/data`/`sync/push`, queued jobs, cron
  tasks.
- Security reviews and the tenancy part of `system-audit`.

## Workflow

1. **Inventory**: list the tenant-owned tables from the live schema (22 tables with
   `organization_id` on 2026-11-27; re-verify) and the migrations `20261115_001/002`.
2. **Context**: confirm where the organization id comes from: `current_organization_id()`
   in `app/Middleware/auth.php`, refreshed by `sync_login()`, guarded by
   `tenant_context.php`. In Laravel, it comes from the authenticated user (or a
   validated membership) and never from input.
3. **Query review**: `grep` each tenant table in `app/Models`, `app/Services` and
   `app/Controllers`. For each query record file:line, the tables, whether it is scoped,
   and the source of the id. Lookups by id must be
   `WHERE id = ? AND organization_id = ?`, including `FOR UPDATE`.
4. **Joins and relationships**: every joined tenant table is scoped, or is joined on a
   matching `organization_id`. Foreign references (product, customer, table, cash
   session) are validated within the same organization.
5. **Entry points**: routes and actions taking ids (IDOR), reports, exports, backups,
   restores (which must never import or overwrite another organization's rows), jobs and
   cron (which must carry an explicit organization), and offline payload ids.
6. **Fix** the smallest scope in the model/service, keeping the return shape
   `['success','error','data','msg']`. In Laravel: a global scope, a `creating` hook and
   a Policy per model, with no `withoutGlobalScopes()` outside reviewed code.
7. **Test**: extend `tests/cross_tenant_test.php` (helpers `tests/Helpers/Tenant.php`).
   An org-A user must not read, update, cancel, pay, export, back up or sync org-B
   rows. Expect not found/403, with org-B data unchanged.

## Project-specific requirements

- Verify the helpers before relying on them. For example, `organization_where()`
  references an `organization_status` column; confirm it exists.
- Suspended organizations and inactive users get 403. A deactivated user is logged out on
  the next request.
- Roles are per organization. There is no cross-organization super-admin unless one is
  designed and approved.
- `sync_log.client_id` is globally unique. Duplicate detection must not reveal another
  organization's data.

## Safety restrictions

- Never accept an organization id from `$_GET`/`$_POST`/JSON/hidden fields/offline queues.
- Never weaken auth, CSRF or role checks. Never disable scoping "temporarily".
- Fixes to the protected files (`tenant_context.php`, `auth.php`, `user_model.php`,
  `stock_model.php`) need an approved task and a reviewed diff.

## Verification

- Every query in the inventory is either scoped or justified as not tenant data.
- The cross-tenant tests pass (real output). The existing tests still pass.

## Deliverables

- Query inventory table (scoped / unscoped / n.a.) with file:line.
- The fixes (if approved) and the cross-tenant tests proving them.
- Remaining risks, marked verified/assumed/unknown.
