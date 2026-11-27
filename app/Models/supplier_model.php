<?php
// ============================================================================
// Suppliers (database queries only).
// ============================================================================

require_once __DIR__ . '/../Helpers/php_helper.php';

// Every supplier with the number of purchases, total bought and amount still owed.
function get_suppliers_with_totals($conn)
{
    $query = "SELECT s.*,
                COUNT(p.id)                   AS purchase_count,
                COALESCE(SUM(p.total_cost),0) AS total_purchased,
                COALESCE(SUM(p.balance),0)    AS outstanding
           FROM suppliers s
           LEFT JOIN purchases p ON p.supplier_id = s.id AND p.status <> 'cancelled'
          WHERE s.organization_id = ?
          GROUP BY s.id
          ORDER BY s.created_at DESC, s.id DESC";
    return executeQuery($query, [supplier_tenant_id()], $conn);
}

// The suppliers list for the list view (paged). Manual count: the query has a
// GROUP BY + LEFT JOIN, so the automatic COUNT(*) rewrite in paged_query would
// count the joined rows instead of the suppliers.
function get_suppliers_page(int $page, int $perPage, $conn)
{
    $count = executeQuery('SELECT COUNT(*) AS total FROM suppliers WHERE organization_id = ?', [supplier_tenant_id()], $conn);
    $total = (int)($count['data'][0]['total'] ?? 0);
    $offset = ($page - 1) * $perPage;
    $rows = executeQuery("SELECT s.*,
                COUNT(p.id)                   AS purchase_count,
                COALESCE(SUM(p.total_cost),0) AS total_purchased,
                COALESCE(SUM(p.balance),0)    AS outstanding
           FROM suppliers s
           LEFT JOIN purchases p ON p.supplier_id = s.id AND p.status <> 'cancelled'
          WHERE s.organization_id = ?
          GROUP BY s.id
          ORDER BY s.created_at DESC, s.id DESC LIMIT " . (int)$perPage . " OFFSET " . (int)$offset, [supplier_tenant_id()], $conn);
    return ['success' => $rows['success'], 'error' => $rows['error'], 'data' => $rows['data'], 'total' => $total];
}

// All suppliers (for filters).
function get_supplier_list($conn)
{
    $query = 'SELECT id, name, status FROM suppliers WHERE organization_id = ? ORDER BY name';
    return executeQuery($query, [supplier_tenant_id()], $conn);
}

// Only active suppliers (for the purchase form).
function get_active_suppliers($conn)
{
    $query = "SELECT id, name FROM suppliers WHERE status = 'active' AND organization_id = ? ORDER BY name";
    return executeQuery($query, [supplier_tenant_id()], $conn);
}

function find_supplier(int $id, $conn)
{
    $query = 'SELECT * FROM suppliers WHERE id = ? AND organization_id = ?';
    return executeQuery($query, [$id, supplier_tenant_id()], $conn);
}

// SUP-0001, SUP-0002, ...
// The sequence is global on purpose: supplier_code is still UNIQUE across all
// organizations until migration 003 (stage S2) makes it per organization.
function next_supplier_code($conn): string
{
    $query = "SELECT COALESCE(MAX(CAST(SUBSTRING(supplier_code, 5) AS UNSIGNED)), 0) + 1 AS next_no
           FROM suppliers WHERE supplier_code LIKE 'SUP-%'";
    $result = executeQuery($query, null, $conn);
    $n = (int)($result['data'][0]['next_no'] ?? 1);
    return 'SUP-' . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
}

function create_supplier(array $d, $conn)
{
    $query = 'INSERT INTO suppliers (organization_id, supplier_code, name, business_name, phone, email, address, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
    $result = executeQuery($query, [supplier_tenant_id(), next_supplier_code($conn), $d['name'], $d['business_name'], $d['phone'], $d['email'], $d['address'], $d['status']], $conn);
    if ($result['success']) {
        $result['data'] = ['id' => mysqli_insert_id($conn)];
    }
    return $result;
}

function update_supplier(int $id, array $d, $conn)
{
    $query = 'UPDATE suppliers SET name = ?, business_name = ?, phone = ?, email = ?, address = ?, status = ? WHERE id = ? AND organization_id = ?';
    return executeQuery($query, [$d['name'], $d['business_name'], $d['phone'], $d['email'], $d['address'], $d['status'], $id, supplier_tenant_id()], $conn);
}

function set_supplier_status(int $id, string $status, $conn)
{
    $query = 'UPDATE suppliers SET status = ? WHERE id = ? AND organization_id = ?';
    return executeQuery($query, [$status, $id, supplier_tenant_id()], $conn);
}

// Totals over the supplier's non-cancelled purchases.
function get_supplier_summary(int $id, $conn)
{
    $query = "SELECT COUNT(*) AS purchase_count,
                COALESCE(SUM(total_cost),0)  AS total_purchased,
                COALESCE(SUM(amount_paid),0) AS total_paid,
                COALESCE(SUM(balance),0)     AS outstanding
           FROM purchases WHERE supplier_id = ? AND status <> 'cancelled' AND organization_id = ?";
    return executeQuery($query, [$id, supplier_tenant_id()], $conn);
}

// Finds a supplier by its exact name (case-insensitive); used by the
// "Other / New..." option so a typed name reuses the existing supplier.
function find_supplier_by_name(string $name, $conn)
{
    $query = 'SELECT id, name, status FROM suppliers WHERE LOWER(name) = ? AND organization_id = ? LIMIT 1';
    return executeQuery($query, [mb_strtolower($name), supplier_tenant_id()], $conn);
}
