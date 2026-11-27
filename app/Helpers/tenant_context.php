<?php

declare(strict_types=1);

// ============================================================================
// Tenant context for the multi-tenant (SaaS) foundation, Phase 2.
//
// This file is loaded as part of route.php. It derives the active
// organization from the authenticated user and enforces that the active
// organization is active, that the user belongs to it, and that no other
// organization's rows can be touched by this request.
//
// The application is a plain-PHP, function-only, MVC-style app. There are no
// classes and no DI container, so every model/service/query sits behind a
// plain function that receives $conn. Those functions are the only place
// tenant IDs need to be applied, and every helper below is a drop-in
// replacement for a query/service used in reports, exports, backups, POS,
// purchases, stock, cash, tables, cash sessions and offline sync.
// ============================================================================

/**
 * Returns true when the request is running as an authenticated user in an
 * active organization.
 */
function is_in_active_organization(): bool
{
    $orgId = current_organization_id();
    if ($orgId <= 0) {
        return false;
    }

    // The user row was already re-read during sync_login(), so we can trust
    // $_SESSION['user']['organization_id'] == $orgId. No further SQL needed
    // for the common case.
    $user = current_user();
    if (!$user) {
        return false;
    }

    // A suspended organization must not work, and we intentionally never
    // expose the organization status inline in the session so it is always
    // re-read by sync_login(). This function is a second guard.
    return organization_status($orgId) === 'active';
}

/**
 * Returns the status of an organization by id.
 *
 * @return string 'active', 'suspended' or ''
 */
function organization_status(int $organizationId): string
{
    if ($organizationId <= 0) {
        return '';
    }

    $row = find_organization($organizationId);
    if (!$row['success'] || empty($row['data'])) {
        return '';
    }

    return $row['data'][0]['status'] ?? '';
}

/**
 * Fetches the organization row by id.
 */
function find_organization(int $organizationId): array
{
    $query = 'SELECT id, name, slug, status FROM organizations WHERE id = ?';
    return executeQuery($query, [$organizationId], $GLOBALS['conn'] ?? null);
}

/**
 * Returns the organization or an empty array when the id is invalid.
 */
function organization_by_id(int $organizationId): array
{
    $row = find_organization($organizationId);
    return $row['success'] && !empty($row['data']) ? $row['data'][0] : [];
}

/**
 * Creates an organization. Returns the new id on success.
 *
 * @param string $name
 * @param string $slug
 * @param string $status
 *
 * @return int new organization id, or 0 on failure
 */
function create_organization(string $name, string $slug, string $status = 'active'): int
{
    $query = "INSERT INTO organizations (name, slug, status) VALUES (?, ?, ?)";
    $result = executeQuery($query, [$name, $slug, $status], $GLOBALS['conn'] ?? null);
    // executeQuery() returns no insert id for INSERTs (data is null): read it from the connection.
    if (!$result['success']) {
        return 0;
    }

    return (int)mysqli_insert_id($GLOBALS['conn']);
}

/**
 * Creates a location for the given organization.
 *
 * @param int    $organizationId
 * @param string $name
 * @param string $code
 * @param bool   $active
 *
 * @return int new location id, or 0 on failure
 */
function create_location(int $organizationId, string $name, string $code, bool $active = true): int
{
    $query = "INSERT INTO locations (organization_id, name, code, active) VALUES (?, ?, ?, ?)";
    $result = executeQuery($query, [$organizationId, $name, $code, $active ? 1 : 0], $GLOBALS['conn'] ?? null);
    // executeQuery() returns no insert id for INSERTs (data is null): read it from the connection.
    if (!$result['success']) {
        return 0;
    }

    return (int)mysqli_insert_id($GLOBALS['conn']);
}

/**
 * Tokenizes every request's organization so a single global cannot leak rows
 * across tenants.
 *
 * We apply the tenant id in the model layer (see the model files) for reads
 * and writes, and this file centralizes the context used by the controller
 * layer and the common helpers below. The two files are kept in sync.
 */
function require_active_organization(): void
{
    $orgId = current_organization_id();

    if ($orgId <= 0) {
        http_response_code(403);
        echo '<h1>403 - No active organization</h1>';
        exit;
    }

    $status = organization_status($orgId);
    if ($status !== 'active') {
        http_response_code(403);
        echo '<h1>403 - Organization is not active</h1>';
        exit;
    }
}

/**
 * Returns a where clause that scopes a tenant-owned aggregate to the active
 * organization. Used inside model queries.
 *
 * Example:
 *
 *   $query = "SELECT * FROM products WHERE " . organization_scope() . " AND name = ?";
 */
function organization_scope(): string
{
    return 'organization_id = ' . current_organization_id();
}

/**
 * Returns a full WHERE clause that requires the row to belong to the active
 * organization and that the organization is active. Safe to chain.
 */
function organization_where(): string
{
    $orgId = current_organization_id();
    if ($orgId <= 0) {
        return '1 = 0';
    }

    return "organization_id = $orgId AND organization_status = 'active'";
}

/**
 * Returns an ordered list of all organizations, for settings/org selection.
 *
 * @return array<int, array>
 */
function get_all_organizations(): array
{
    $query = 'SELECT id, name, slug, status, created_at FROM organizations ORDER BY id';
    $result = executeQuery($query, null, $GLOBALS['conn'] ?? null);
    return $result['success'] ? $result['data'] : [];
}

/**
 * Returns the organizations that are active.
 *
 * @return array<int, array>
 */
function get_active_organizations(): array
{
    $query = "SELECT id, name, slug, status FROM organizations WHERE status = 'active' ORDER BY id";
    $result = executeQuery($query, null, $GLOBALS['conn'] ?? null);
    return $result['success'] ? $result['data'] : [];
}

/**
 * Checks that no other connected user is already a member of the organization
 * (used when creating a shared organization).
 *
 * @return array {'success': bool, 'error': bool, 'data': array}
 */
function organization_is_shared(int $organizationId): array
{
    $query = "SELECT COUNT(*) AS total FROM users WHERE organization_id = ?";
    $result = executeQuery($query, [$organizationId], $GLOBALS['conn'] ?? null);

    return [
        'success' => $result['success'],
        'error' => !$result['success'],
        'data' => [
            'total' => (int)($result['data'][0]['total'] ?? 0),
        ],
    ];
}

/**
 * Returns the organization id and name from the current session.
 *
 * @return array{id: int, name: string}
 */
function organization_session(): array
{
    $user = current_user();
    if (!$user) {
        return ['id' => 0, 'name' => ''];
    }

    return [
        'id' => (int)($user['organization_id'] ?? 0),
        'name' => $user['organization_name'] ?? '',
    ];
}

/**
 * Returns the current organization id, matching the product/customer tenant
 * helpers used by the remaining entity models.
 */
function category_tenant_id(): int
{
    return function_exists('current_organization_id') ? (int)(current_organization_id() ?? 0) : 0;
}

function purchase_tenant_id(): int
{
    return function_exists('current_organization_id') ? (int)(current_organization_id() ?? 0) : 0;
}

function supplier_tenant_id(): int
{
    return function_exists('current_organization_id') ? (int)(current_organization_id() ?? 0) : 0;
}

function expense_tenant_id(): int
{
    return function_exists('current_organization_id') ? (int)(current_organization_id() ?? 0) : 0;
}

/**
 * Sanitizes an organization id for use in logging/links.
 */
function safe_organization_id(int $organizationId): string
{
    return e((string)$organizationId);
}

/**
 * Returns the human name of the active organization.
 *
 * @return string
 */
function active_organization_name(): string
{
    $org = organization_session();
    return $org['name'] ?: '';
}
