<?php
// ============================================================================
// Expenses (database queries only).
// ============================================================================

require_once __DIR__ . '/../Helpers/php_helper.php';

function get_expense_categories($conn)
{
    $query = "SELECT id, name FROM expense_categories WHERE status = 'active' AND organization_id = ? ORDER BY id";
    return executeQuery($query, [expense_tenant_id()], $conn);
}

// True when the category belongs to the current organization (any status).
// The online expense form must never link another organization's category (P-025).
function expense_category_in_organization(int $id, $conn): bool
{
    $result = executeQuery('SELECT id FROM expense_categories WHERE id = ? AND organization_id = ?', [$id, expense_tenant_id()], $conn);
    return $result['success'] && !empty($result['data']);
}

function find_expense_category(int $id, $conn)
{
    $query = "SELECT * FROM expense_categories WHERE id = ? AND status = 'active' AND organization_id = ?";
    return executeQuery($query, [$id, expense_tenant_id()], $conn);
}

// $f: category (id), from, to
// Paged: returns ['success','data','total'].
function search_expenses(array $f, int $page, int $perPage, $conn)
{
    $query = 'SELECT e.*, c.name AS category_name, u.full_name AS recorded_name
              FROM expenses e
              JOIN expense_categories c ON c.id = e.expense_category_id
              LEFT JOIN users u         ON u.id = e.recorded_by
             WHERE e.organization_id = ? AND c.organization_id = ?';
    $params = [expense_tenant_id(), expense_tenant_id()];
    if (($f['category'] ?? 0) > 0) {
        $query .= ' AND e.expense_category_id = ?';
        $params[] = $f['category'];
    }
    if (looks_like_date($f['from'] ?? '')) {
        $query .= ' AND e.expense_date >= ?';
        $params[] = $f['from'];
    }
    if (looks_like_date($f['to'] ?? '')) {
        $query .= ' AND e.expense_date <= ?';
        $params[] = $f['to'];
    }
    $query .= ' ORDER BY e.expense_date DESC, e.id DESC';
    return paged_query($query, $params, $page, $perPage, $conn);
}

// EXP-0001, EXP-0002, ...
// The sequence is global on purpose: expense_code is still UNIQUE across all
// organizations until migration 003 (stage S2) makes it per organization.
function next_expense_code($conn): string
{
    $query = "SELECT COALESCE(MAX(CAST(SUBSTRING(expense_code, 5) AS UNSIGNED)), 0) + 1 AS next_no
           FROM expenses WHERE expense_code LIKE 'EXP-%'";
    $result = executeQuery($query, null, $conn);
    $n = (int)($result['data'][0]['next_no'] ?? 1);
    return 'EXP-' . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
}

function insert_expense(array $d, ?int $sessionId, int $userId, $conn)
{
    $query = 'INSERT INTO expenses
               (organization_id, expense_code, expense_category_id, cash_session_id, description, amount, payment_method, expense_date, recorded_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $result = executeQuery($query, [
        expense_tenant_id(), next_expense_code($conn), $d['category_id'], $sessionId, $d['description'],
        $d['amount'], $d['payment_method'], $d['expense_date'], $userId,
    ], $conn);
    if ($result['success']) {
        $result['data'] = ['id' => mysqli_insert_id($conn)];
    }
    return $result;
}

// Finds an expense category by exact name (case-insensitive).
function find_expense_category_by_name(string $name, $conn)
{
    $query = 'SELECT id, name, status FROM expense_categories WHERE LOWER(name) = ? AND organization_id = ? LIMIT 1';
    return executeQuery($query, [mb_strtolower($name), expense_tenant_id()], $conn);
}

function insert_expense_category(string $name, $conn)
{
    $query = "INSERT INTO expense_categories (organization_id, name, status) VALUES (?, ?, 'active')";
    $result = executeQuery($query, [expense_tenant_id(), $name], $conn);
    if ($result['success']) {
        $result['data'] = ['id' => mysqli_insert_id($conn)];
    }
    return $result;
}
