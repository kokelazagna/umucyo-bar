<?php
// ============================================================================
// Organization export (database queries only).
// K1 (DECISIONS.md P-054, closes audit C5): every query is limited to the
// session organization. Full database backups and restores are platform
// operations (mysqldump by the operator, D-010), not part of the web app.
// The export rules live in backup_service.
// ============================================================================

require_once __DIR__ . '/../Helpers/php_helper.php';

// The tables in an organization export and how each one is limited to the
// session organization:
//   'org'    -> the table's own organization_id column
//   'self'   -> organizations: only the session organization's row
//   'lookup' -> roles: shared names, no organization data
//   [parent_table, column] -> rows whose parent belongs to the organization
// Any other table (schema_migrations, Laravel tables...) is never exported.
function backup_export_tables(): array
{
    return [
        'organizations'         => 'self',
        'roles'                 => 'lookup',
        'users'                 => 'org',
        'locations'             => 'org',
        'categories'            => 'org',
        'products'              => 'org',
        'product_units'         => ['products', 'product_id'],
        'product_price_history' => ['products', 'product_id'],
        'suppliers'             => 'org',
        'purchases'             => 'org',
        'purchase_items'        => ['purchases', 'purchase_id'],
        'stock_adjustments'     => 'org',
        'stock_movements'       => 'org',
        'customers'             => 'org',
        'sales'                 => 'org',
        'sale_items'            => ['sales', 'sale_id'],
        'payments'              => ['sales', 'sale_id'],
        'customer_debts'        => 'org',
        'debt_payments'         => 'org',
        'cash_sessions'         => 'org',
        'cash_transactions'     => 'org',
        'expense_categories'    => 'org',
        'expenses'              => 'org',
        'bar_areas'             => 'org',
        'bar_tables'            => ['bar_areas', 'area_id'],
        'table_sessions'        => 'org',
        'orders'                => 'org',
        'order_items'           => 'org',
        'sync_log'              => 'org',
        'audit_logs'            => 'org',
    ];
}

// Columns never exported (secrets).
function backup_hidden_columns(): array
{
    return ['users' => ['password_hash', 'remember_token']];
}

// Names of the exported tables that exist in this database, in export order.
function get_backup_table_names($conn): array
{
    $query  = 'SELECT table_name AS name FROM information_schema.tables WHERE table_schema = ?';
    $result = executeQuery($query, [DB_NAME], $conn);
    $exists = [];
    foreach ($result['data'] as $row) {
        $exists[$row['name'] ?? $row['TABLE_NAME']] = true;
    }
    return array_values(array_filter(array_keys(backup_export_tables()), fn ($t) => isset($exists[$t])));
}

// The exported columns of one table, in table order (secrets left out).
function get_backup_columns(string $table, $conn): array
{
    $query  = 'SELECT column_name AS name FROM information_schema.columns
                WHERE table_schema = ? AND table_name = ? ORDER BY ordinal_position';
    $result = executeQuery($query, [DB_NAME, $table], $conn);
    $hidden = backup_hidden_columns()[$table] ?? [];
    $columns = [];
    foreach ($result['data'] as $row) {
        $name = $row['name'] ?? $row['COLUMN_NAME'];
        if (!in_array($name, $hidden, true)) {
            $columns[] = $name;
        }
    }
    return $columns;
}

// FROM + WHERE limiting $table to the session organization, with its parameters.
function backup_scope(string $table): array
{
    $rule = backup_export_tables()[$table] ?? null;
    $org  = current_organization_id();
    if ($rule === null || $org <= 0) {
        throw new RuntimeException('This table is not part of an organization export.');
    }
    if ($rule === 'org') {
        return ['`' . $table . '` WHERE organization_id = ?', [$org]];
    }
    if ($rule === 'self') {
        return ['`' . $table . '` WHERE id = ?', [$org]];
    }
    if ($rule === 'lookup') {
        return ['`' . $table . '`', []];
    }
    [$parent, $column] = $rule;
    return ['`' . $table . '` WHERE `' . $column . '` IN (SELECT id FROM `' . $parent . '` WHERE organization_id = ?)', [$org]];
}

// The organization's rows of one table (exported columns only), oldest first.
function get_all_table_rows(string $table, $conn)
{
    [$from, $params] = backup_scope($table);
    $columns = get_backup_columns($table, $conn);
    $query = 'SELECT `' . implode('`, `', $columns) . '` FROM ' . $from . ' ORDER BY id';
    return executeQuery($query, $params ?: null, $conn);
}

// Number of the organization's rows of one table (shown on the export page).
function count_table_rows(string $table, $conn): int
{
    [$from, $params] = backup_scope($table);
    $result = executeQuery('SELECT COUNT(*) AS total FROM ' . $from, $params ?: null, $conn);
    return (int)($result['data'][0]['total'] ?? 0);
}
