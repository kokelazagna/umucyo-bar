<?php
// ============================================================================
// B11 parity: the normalized state of ONE organization's users and audit trail,
// built with the same SQL for the legacy reference run and the Laravel replay.
// Shared by tests/legacy_admin_reference.php (mysqli) and
// platform/tests/Feature/Admin/AdminParityTest.php (Laravel DB).
//
// Normalization: the run token becomes {run}; user ids become usernames (users
// of the scenario) or the fixture role; session events (login, logout,
// organization switch: only the Laravel replay signs in) are left out; every
// value is a string or null.
// ============================================================================

const ADMIN_SESSION_EVENTS = ['login', 'logout', 'organization_switched'];

/** Replace {run}, {today}, {owner} and {manager} in every string of a scenario value. */
function admin_fill(mixed $value, string $run, array $fixtureUsernames): mixed
{
    if (is_array($value)) {
        return array_map(fn ($v) => admin_fill($v, $run, $fixtureUsernames), $value);
    }
    if (!is_string($value)) {
        return $value;
    }
    return strtr($value, [
        '{run}' => $run,
        '{today}' => date('Y-m-d'),
        '{owner}' => $fixtureUsernames['owner'],
        '{manager}' => $fixtureUsernames['manager'],
    ]);
}

function admin_norm(?string $value, string $run): ?string
{
    return $value === null ? null : str_replace($run, '{run}', $value);
}

/**
 * @param callable(string, array): list<array<string, mixed>> $select  runs a SELECT, returns assoc rows
 * @param array<int, string> $roleByUser  fixture user id => role name
 */
function admin_snapshot(callable $select, int $orgId, string $run, array $roleByUser): array
{
    $usernames = [];
    foreach ($select('SELECT id, username FROM users WHERE organization_id = ?', [$orgId]) as $row) {
        $row = (array)$row;
        $usernames[(int)$row['id']] = admin_norm($row['username'], $run);
    }

    $users = [];
    foreach ($select('SELECT u.full_name, u.username, u.email, u.phone, r.name AS role, u.status
                        FROM users u JOIN roles r ON r.id = u.role_id
                       WHERE u.organization_id = ? ORDER BY u.id', [$orgId]) as $row) {
        $users[] = array_map(fn ($v) => admin_norm($v === null ? null : (string)$v, $run), array_values((array)$row));
    }

    $audit = [];
    foreach ($select('SELECT user_id, action, entity_type, entity_id, details FROM audit_logs
                       WHERE organization_id = ? ORDER BY id', [$orgId]) as $row) {
        $row = (array)$row;
        if (in_array($row['action'], ADMIN_SESSION_EVENTS, true)) {
            continue;
        }
        $audit[] = [
            $roleByUser[(int)$row['user_id']] ?? 'user?',
            $row['action'],
            $row['entity_type'],
            $row['entity_id'] === null ? null : ($usernames[(int)$row['entity_id']] ?? 'id?'),
            admin_norm($row['details'], $run),
        ];
    }

    return ['users' => $users, 'audit_logs' => $audit];
}

/**
 * One audit search result, normalized: [action, entity username, details, actor full name]
 * newest first, session events left out.
 *
 * @param list<array{action: string, entity_id: ?int, details: ?string, full_name: ?string}> $rows
 */
function admin_audit_result(array $rows, string $run, array $usernames): array
{
    $out = [];
    foreach ($rows as $row) {
        if (in_array($row['action'], ADMIN_SESSION_EVENTS, true)) {
            continue;
        }
        $out[] = [
            $row['action'],
            $row['entity_id'] === null ? null : ($usernames[(int)$row['entity_id']] ?? 'id?'),
            admin_norm($row['details'], $run),
            admin_norm($row['full_name'], $run),
        ];
    }
    return $out;
}
