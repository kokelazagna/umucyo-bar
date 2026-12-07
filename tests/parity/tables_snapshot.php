<?php
// ============================================================================
// B8 parity: the normalized table-tab state of ONE organization (areas,
// tables, table sessions, rounds and draft lines, sales, lines, payments,
// stock movements, products, cash, customers, debts, audit trail), built
// with the same SQL for the legacy reference run and the Laravel replay.
// Shared by tests/legacy_tables_reference.php (mysqli) and
// platform/tests/Feature/Tables/TablesParityTest.php.
//
// Normalization (as B7 sales_snapshot): run token → {run} (upper-cased in
// table codes → {RUN}), today → {today}; records become ordinals of the
// organization; receipt numbers inside texts become "sale #N"; database ids
// inside texts ("session #123", "line #45", "round #67" = an orders id) become
// ordinals ("session @N", "line @N", "round @N"); user ids become role names;
// every value is a string or null.
// sync_log is not compared: only Laravel writes it (P-033 / U1).
//
// tables_fixture(): the two states no legacy screen can set, written as the
// SAME rows on both sides: a table taken out of service (bar_tables.status)
// and a product made inactive between a draft and its serve.
// ============================================================================

/**
 * @param callable(string, array): void $exec
 */
function tables_fixture(callable $exec, int $orgId, string $what, string $name): void
{
    match ($what) {
        'table_out_of_service' => $exec("UPDATE bar_tables t JOIN bar_areas a ON a.id = t.area_id SET t.status = 'out_of_service'
                                          WHERE a.organization_id = ? AND t.code = ?", [$orgId, $name]),
        'product_inactive' => $exec("UPDATE products SET status = 'inactive' WHERE organization_id = ? AND name = ?", [$orgId, $name]),
        'product_active' => $exec("UPDATE products SET status = 'active' WHERE organization_id = ? AND name = ?", [$orgId, $name]),
    };
}

/**
 * Id → ordinal maps used to normalize messages and texts.
 *
 * @param callable(string, array): list<array<string, mixed>> $select
 * @return array{text: array<string, string>, sale: array<int, string>, tsession: array<int, string>, line: array<int, string>, order: array<int, string>, purchase: array<int, string>, session: array<int, string>}
 */
function tables_ordinals(callable $select, int $orgId): array
{
    $q = fn (string $sql) => array_map(fn ($row) => (array)$row, $select($sql, [$orgId]));
    $ordinal = function (string $sql, string $label) use ($q): array {
        $map = [];
        foreach ($q($sql) as $i => $row) {
            $map[(int)$row['id']] = $label . ' #' . ($i + 1);
        }
        return $map;
    };
    $maps = [
        'sale' => $ordinal('SELECT id FROM sales WHERE organization_id = ? ORDER BY id', 'sale'),
        'session' => $ordinal('SELECT id FROM cash_sessions WHERE organization_id = ? ORDER BY id', 'session'),
        'tsession' => $ordinal('SELECT id FROM table_sessions WHERE organization_id = ? ORDER BY id', 'table session'),
        'purchase' => $ordinal('SELECT id FROM purchases WHERE organization_id = ? ORDER BY id', 'purchase'),
        'line' => $ordinal('SELECT i.id FROM sale_items i JOIN sales s ON s.id = i.sale_id WHERE s.organization_id = ? ORDER BY i.id', 'line'),
        'order' => $ordinal('SELECT id FROM orders WHERE organization_id = ? ORDER BY id', 'order'),
        'text' => [],
    ];
    foreach ($q('SELECT id, reference_no FROM purchases WHERE organization_id = ? ORDER BY id') as $row) {
        $maps['text'][$row['reference_no']] = $maps['purchase'][(int)$row['id']];
    }
    foreach ($q('SELECT id, receipt_no FROM sales WHERE organization_id = ? ORDER BY id') as $row) {
        $maps['text'][$row['receipt_no']] = $maps['sale'][(int)$row['id']];
    }
    return $maps;
}

/** Normalizes one text (a message, a note, an audit detail). */
function tables_norm_text(?string $value, array $maps, string $run, string $today): ?string
{
    if ($value === null) {
        return null;
    }
    $value = strtr($value, $maps['text']);
    $value = str_replace([$run, strtoupper($run), $today], ['{run}', '{RUN}', '{today}'], $value);
    $value = preg_replace_callback('/\b(session|line|round) #(\d+)/i', function (array $m) use ($maps): string {
        $map = $maps[['line' => 'line', 'round' => 'order'][strtolower($m[1])] ?? 'tsession'];
        $label = $map[(int)$m[2]] ?? null;
        return $m[1] . ' @' . ($label === null ? '?' : substr($label, strrpos($label, '#') + 1));
    }, $value);
    return preg_replace('/\b(PRD|SUP|CUS|EXP)-\d{4,}\b/', '$1-####', $value);
}

/**
 * @param callable(string, array): list<array<string, mixed>> $select
 * @param array<int, string> $roleByUser
 */
function tables_snapshot(callable $select, int $orgId, string $run, string $today, array $roleByUser): array
{
    $q = fn (string $sql) => array_map(fn ($row) => (array)$row, $select($sql, [$orgId]));
    $maps = tables_ordinals($select, $orgId);
    $norm = fn ($value) => $value === null ? null : tables_norm_text((string)$value, $maps, $run, $today);
    $role = fn ($id) => $id === null ? null : ($roleByUser[(int)$id] ?? 'user?');
    $of = fn (string $map) => fn ($id) => $id === null ? null : ($maps[$map][(int)$id] ?? $map . '?');
    $order = [];
    foreach ($q('SELECT id FROM orders WHERE organization_id = ? ORDER BY id') as $i => $row) {
        $order[(int)$row['id']] = 'order #' . ($i + 1);
    }
    $names = ['sale' => $maps['sale'], 'table_session' => $maps['tsession'], 'cash_session' => $maps['session'], 'purchase' => $maps['purchase']];
    foreach (['customer' => 'SELECT id, full_name AS name FROM customers WHERE organization_id = ?',
              'product' => 'SELECT id, name FROM products WHERE organization_id = ?',
              'category' => 'SELECT id, name FROM categories WHERE organization_id = ?',
              'bar_area' => 'SELECT id, name FROM bar_areas WHERE organization_id = ?',
              'bar_table' => 'SELECT t.id, t.code AS name FROM bar_tables t JOIN bar_areas a ON a.id = t.area_id WHERE a.organization_id = ?'] as $type => $sql) {
        foreach ($q($sql) as $row) {
            $names[$type][(int)$row['id']] = $norm($row['name']);
        }
    }
    $ref = fn ($type, $id) => $id === null ? null : ($names[$type][(int)$id] ?? ($type === null ? (string)$id : 'id?'));
    $rows = function (string $sql, array $map = []) use ($q, $norm): array {
        $out = [];
        foreach ($q($sql) as $row) {
            foreach ($row as $col => $value) {
                $row[$col] = isset($map[$col]) ? $map[$col]($value, $row) : $norm($value);
            }
            $out[] = array_values($row);
        }
        return $out;
    };
    $saleOf = $of('sale');
    $sessionOf = $of('session');
    $tsessionOf = $of('tsession');
    $orderOf = fn ($id) => $id === null ? null : ($order[(int)$id] ?? 'order?');

    $snapshot = [
        'bar_areas' => $rows('SELECT name, sort_order, active FROM bar_areas WHERE organization_id = ? ORDER BY id'),
        'bar_tables' => $rows('SELECT t.code, a.name AS area, t.capacity, t.status, t.active, t.floor_position
                                 FROM bar_tables t JOIN bar_areas a ON a.id = t.area_id WHERE a.organization_id = ? ORDER BY t.id'),
        'table_sessions' => $rows('SELECT s.id, t.code AS table_code, s.opened_by, s.assigned_waiter_id, s.status, s.closed_at IS NOT NULL AS closed, s.closed_by, s.notes
                                     FROM table_sessions s JOIN bar_tables t ON t.id = s.table_id WHERE s.organization_id = ? ORDER BY s.id',
            ['id' => $tsessionOf, 'opened_by' => $role, 'assigned_waiter_id' => $role, 'closed_by' => $role]),
        'orders' => $rows('SELECT id, table_session_id, sales_channel, created_by, state FROM orders WHERE organization_id = ? ORDER BY id',
            ['id' => $orderOf, 'table_session_id' => $tsessionOf, 'created_by' => $role]),
        'order_items' => $rows('SELECT i.order_id, p.name AS product, u.unit_name, i.conversion_factor_snapshot, i.unit_price_snapshot, i.unit_cost_snapshot,
                                       i.quantity, i.base_quantity, i.state, i.served_at IS NOT NULL AS served, i.served_by
                                  FROM order_items i JOIN products p ON p.id = i.product_id JOIN product_units u ON u.id = i.unit_id
                                 WHERE i.organization_id = ? ORDER BY i.id',
            ['order_id' => $orderOf, 'served_by' => $role]),
        'sales' => $rows('SELECT s.id, c.full_name AS customer, s.table_session_id, s.cash_session_id, s.subtotal, s.discount,
                                 s.total_amount, s.amount_paid, s.credit_amount, s.status, s.sold_by, s.discount_by, s.cancelled_by,
                                 s.cancelled_at IS NOT NULL AS cancelled, s.cancel_reason
                            FROM sales s LEFT JOIN customers c ON c.id = s.customer_id WHERE s.organization_id = ? ORDER BY s.id',
            ['id' => $saleOf, 'table_session_id' => $tsessionOf, 'cash_session_id' => $sessionOf, 'sold_by' => $role, 'discount_by' => $role, 'cancelled_by' => $role]),
        'sale_items' => $rows('SELECT i.sale_id, p.name AS product, u.unit_name, i.quantity, i.base_quantity, i.unit_price, i.unit_cost, i.subtotal, i.cost_total, i.line_status
                                 FROM sale_items i JOIN sales s ON s.id = i.sale_id JOIN products p ON p.id = i.product_id JOIN product_units u ON u.id = i.unit_id
                                WHERE s.organization_id = ? ORDER BY i.id',
            ['sale_id' => $saleOf]),
        'payments' => $rows('SELECT p.sale_id, p.method, p.amount, p.reference, p.received_by
                               FROM payments p JOIN sales s ON s.id = p.sale_id WHERE s.organization_id = ? ORDER BY p.id',
            ['sale_id' => $saleOf, 'received_by' => $role]),
        'stock_movements' => $rows('SELECT p.name AS product, m.movement_type, m.quantity_change, m.balance_after, m.unit_cost, m.reference_type, m.reference_id, m.reason, m.created_by
                                      FROM stock_movements m JOIN products p ON p.id = m.product_id WHERE m.organization_id = ? ORDER BY m.id',
            ['created_by' => $role, 'reference_id' => fn ($id, $row) => in_array($row['reference_type'], ['sale', 'purchase'], true) ? $ref($row['reference_type'], $id) : ($id === null ? null : 'ref')]),
        'products' => $rows('SELECT name, quantity_in_stock, avg_cost, purchase_price, status FROM products WHERE organization_id = ? ORDER BY id'),
        'cash_sessions' => $rows('SELECT id, opening_balance, expected_closing, counted_closing, variance, status, notes, opened_by, closed_by
                                    FROM cash_sessions WHERE organization_id = ? ORDER BY id',
            ['id' => $sessionOf, 'opened_by' => $role, 'closed_by' => $role]),
        'cash_transactions' => $rows('SELECT cash_session_id, txn_type, direction, amount, reference_type, reference_id, description, recorded_by
                                        FROM cash_transactions WHERE organization_id = ? ORDER BY id',
            ['cash_session_id' => $sessionOf, 'recorded_by' => $role, 'reference_id' => fn ($id, $row) => $ref($row['reference_type'], $id)]),
        'customers' => $rows('SELECT customer_code, full_name, credit_limit, current_debt, status FROM customers WHERE organization_id = ? ORDER BY id'),
        'customer_debts' => $rows('SELECT c.full_name AS customer, d.sale_id, d.original_amount, d.paid_amount, d.balance, d.status
                                     FROM customer_debts d JOIN customers c ON c.id = d.customer_id WHERE d.organization_id = ? ORDER BY d.id',
            ['sale_id' => $saleOf]),
    ];

    $snapshot['audit_logs'] = [];
    foreach ($q("SELECT user_id, action, entity_type, entity_id, details FROM audit_logs
                  WHERE organization_id = ? AND action NOT IN ('login', 'logout', 'organization_switched') ORDER BY id") as $row) {
        $snapshot['audit_logs'][] = [$role($row['user_id']), $row['action'], $row['entity_type'],
            $row['entity_id'] === null ? null : ($names[$row['entity_type']][(int)$row['entity_id']] ?? 'id?'), $norm($row['details'])];
    }

    return $snapshot;
}
