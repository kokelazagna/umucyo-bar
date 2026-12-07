<?php
// ============================================================================
// Users and roles (database queries only).
// ============================================================================

require_once __DIR__ . '/../Helpers/php_helper.php';

// Used by the login: finds the user by username OR email (an exact username match wins).
function find_user_by_username(string $login, $conn)
{
    $orgId = current_organization_id();
    if ($orgId <= 0) {
        // The login page runs before the tenant context is set, so fall back
        // to working in the default organization rather than hiding the user.
        $orgId = 1;
    }

    $query = 'SELECT u.*, r.name AS role_name
           FROM users u
           JOIN roles r ON r.id = u.role_id
          WHERE (u.username = ? OR u.email = ?) AND u.organization_id = ?
          ORDER BY (u.username = ?) DESC
          LIMIT 1';
    return executeQuery($query, [$login, $login, $orgId, $login], $conn);
}

// Used by the middleware after login: reads only the status and the role name.
function get_user_role_status($conn, int $id)
{
    // Select the columns the middleware reads. Do NOT read organizationStatus
    // here: that column lives in the organizations table, not in users, and the
    // old version caused login to always fail.
    $query = 'SELECT u.status AS uStatus, u.full_name AS uFullName, u.organization_id AS organizationId, r.name AS uRoleName
           FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?';
    return executeQuery($query, [$id], $conn);
}

function touch_last_login($conn, int $id)
{
    $query = 'UPDATE users SET last_login_at = NOW() WHERE id = ?';
    return executeQuery($query, [$id], $conn);
}

function get_all_users($conn)
{
    $query = 'SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.organization_id = ? ORDER BY u.full_name';
    return executeQuery($query, [current_organization_id()], $conn);
}

// The users list for the list view (paged). The dropdowns use get_all_users().
function get_users_page(int $page, int $perPage, $conn)
{
    $query = 'SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.organization_id = ? ORDER BY u.created_at DESC, u.id DESC';
    return paged_query($query, [current_organization_id()], $page, $perPage, $conn);
}

// $lock (K3): inside a transaction, read the latest committed row and lock it.
function find_user(int $id, $conn, bool $lock = false)
{
    $query = 'SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id
          WHERE u.id = ? AND u.organization_id = ?' . ($lock ? ' FOR UPDATE' : '');
    return executeQuery($query, [$id, current_organization_id()], $conn);
}

function get_roles($conn)
{
    $query = 'SELECT id, name FROM roles ORDER BY id';
    return executeQuery($query, null, $conn);
}

// $excludeId lets an edited user keep their own username/email.
function username_exists(string $username, int $excludeId, $conn): bool
{
    $query = 'SELECT COUNT(*) AS total FROM users WHERE username = ? AND id <> ?';
    $result = executeQuery($query, [$username, $excludeId], $conn);
    return $result['success'] && (int)($result['data'][0]['total'] ?? 0) > 0;
}

function email_exists(string $email, int $excludeId, $conn): bool
{
    $query = 'SELECT COUNT(*) AS total FROM users WHERE email = ? AND id <> ?';
    $result = executeQuery($query, [$email, $excludeId], $conn);
    return $result['success'] && (int)($result['data'][0]['total'] ?? 0) > 0;
}

function count_active_owners(int $excludeId, $conn): int
{
    $query = "SELECT COUNT(*) AS total FROM users u JOIN roles r ON r.id = u.role_id
          WHERE r.name = 'owner' AND u.status = 'active' AND u.id <> ? AND u.organization_id = ?";
    $result = executeQuery($query, [$excludeId, current_organization_id()], $conn);
    return (int)($result['data'][0]['total'] ?? 0);
}

// K3 (P-054): locks the organization's active owner rows until the end of the
// transaction, so two owners changing each other at the same moment are checked
// one after the other (the last active owner is always kept). Count the owners
// from THIS result (other_active_owners): a locking read sees the latest committed
// rows, while a plain SELECT later in the same transaction may still see the
// snapshot from before the other owner's change (REPEATABLE READ).
function lock_active_owners($conn)
{
    $query = "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
          WHERE r.name = 'owner' AND u.status = 'active' AND u.organization_id = ? FOR UPDATE";
    return executeQuery($query, [current_organization_id()], $conn);
}

// The active owners of lock_active_owners() other than $excludeId.
function other_active_owners(array $lockedOwners, int $excludeId): int
{
    return count(array_filter($lockedOwners, fn ($row) => (int)$row['id'] !== $excludeId));
}

function create_user(array $d, string $hash, $conn)
{
    $query = 'INSERT INTO users (organization_id, role_id, full_name, username, email, phone, password_hash, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
    $result = executeQuery($query, [current_organization_id(), $d['role_id'], $d['full_name'], $d['username'], $d['email'], $d['phone'], $hash, $d['status']], $conn);
    if ($result['success']) {
        $result['data'] = ['id' => mysqli_insert_id($conn)];
    }
    return $result;
}

// $hash = new password hash, or null to keep the current password.
function update_user(int $id, array $d, ?string $hash, $conn)
{
    $query    = 'UPDATE users SET role_id = ?, full_name = ?, username = ?, email = ?, phone = ?, status = ?';
    $params = [$d['role_id'], $d['full_name'], $d['username'], $d['email'], $d['phone'], $d['status']];
    if ($hash !== null) {
        $query .= ', password_hash = ?';
        $params[] = $hash;
    }
    $query .= ' WHERE id = ? AND organization_id = ?';
    $params[] = $id;
    $params[] = current_organization_id();
    return executeQuery($query, $params, $conn);
}

function set_user_status(int $id, string $status, $conn)
{
    $query = 'UPDATE users SET status = ? WHERE id = ? AND organization_id = ?';
    return executeQuery($query, [$status, $id, current_organization_id()], $conn);
}
