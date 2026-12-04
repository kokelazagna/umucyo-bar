<?php
// ============================================================================
// B7 parity: the normalized sales state of ONE organization (sales, lines,
// payments, stock movements, products, cash sessions and movements,
// customers, debts, debt payments, table sessions and tables, audit trail),
// built with the same SQL for the legacy reference run and the Laravel replay.
// Shared by tests/legacy_sales_reference.php (mysqli) and
// platform/tests/Feature/Sales/SalesParityTest.php.
//
// Normalization: run token → {run}, today → {today}; records become ordinals
// of the organization ("sale #N", "session #N", "table session #N",
// "purchase #N"); receipt and purchase numbers inside texts become "sale #N" /
// "purchase #N"; CUS/PRD/SUP-#### keep their prefix;
// user ids become role names; every value is a string or null. Money and
// cost are compared to the last stored digit. sync_log is not compared:
// only Laravel writes it (P-027 / S1).
//
// sales_table_bill(): a settled table bill (closed table session, completed
// sale with one bottle paid by Mobile Money, stock moved) written as the SAME
// rows on both sides, because the table workflows are B8 (P-030).
// ============================================================================

/**
 * @param callable(string, array): list<array<string, mixed>> $select
 * @param callable(string, array): int $insert  runs an INSERT, returns the new id
 * @param callable(string, array): void $exec
 */
function sales_table_bill(callable $select, callable $insert, callable $exec, int $orgId, int $userId, string $run, string $product): void
{
    $p = (array)$select('SELECT id, quantity_in_stock, avg_cost FROM products WHERE organization_id = ? AND name = ?', [$orgId, $product])[0];
    $unit = (int)array_values((array)$select("SELECT id FROM product_units WHERE product_id = ? AND unit_name = 'bottle'", [(int)$p['id']])[0])[0];
    $session = $select("SELECT id FROM cash_sessions WHERE organization_id = ? AND status = 'open' ORDER BY id DESC LIMIT 1", [$orgId]);
    $area = $insert('INSERT INTO bar_areas (organization_id, name, sort_order, active) VALUES (?, ?, ?, ?)', [$orgId, "Area $run", 1, 1]);
    $table = $insert('INSERT INTO bar_tables (code, area_id, status) VALUES (?, ?, ?)', ["T$run", $area, 'available']);
    $tsession = $insert("INSERT INTO table_sessions (organization_id, table_id, opened_by, status, closed_at, closed_by) VALUES (?, ?, ?, 'closed', NOW(), ?)",
        [$orgId, $table, $userId, $userId]);
    $sale = $insert("INSERT INTO sales (organization_id, receipt_no, table_session_id, cash_session_id, subtotal, discount, total_amount, amount_paid, credit_amount, status, sold_by)
                     VALUES (?, ?, ?, ?, 1000, 0, 1000, 1000, 0, 'completed', ?)",
        [$orgId, "TB-$run", $tsession, $session ? (int)array_values((array)$session[0])[0] : null, $userId]);
    $cost = (string)$p['avg_cost'];
    $insert('INSERT INTO sale_items (sale_id, product_id, unit_id, quantity, base_quantity, unit_price, unit_cost, subtotal, cost_total) VALUES (?, ?, ?, 1, 1, 1000, ?, 1000, ?)',
        [$sale, (int)$p['id'], $unit, $cost, number_format(round((float)$cost, 2), 2, '.', '')]);
    $insert("INSERT INTO payments (sale_id, method, amount, reference, received_by) VALUES (?, 'mobile_money', 1000, NULL, ?)", [$sale, $userId]);
    $balance = (int)$p['quantity_in_stock'] - 1;
    $exec('UPDATE products SET quantity_in_stock = ? WHERE id = ? AND organization_id = ?', [$balance, (int)$p['id'], $orgId]);
    $insert("INSERT INTO stock_movements (organization_id, product_id, movement_type, quantity_change, balance_after, unit_cost, reference_type, reference_id, reason, created_by)
             VALUES (?, ?, 'sale', -1, ?, ?, 'sale', ?, ?, ?)", [$orgId, (int)$p['id'], $balance, $cost, $sale, "Table bill TB-$run", $userId]);
}

/**
 * @param callable(string, array): list<array<string, mixed>> $select
 * @param array<int, string> $roleByUser
 */
function sales_snapshot(callable $select, int $orgId, string $run, string $today, array $roleByUser): array
{
    $q = fn (string $sql) => array_map(fn ($row) => (array)$row, $select($sql, [$orgId]));
    $ordinal = function (string $sql, string $label) use ($q): array {
        $map = [];
        foreach ($q($sql) as $i => $row) {
            $map[(int)$row['id']] = $label . ' #' . ($i + 1);
        }
        return $map;
    };
    $sale = $ordinal('SELECT id FROM sales WHERE organization_id = ? ORDER BY id', 'sale');
    $session = $ordinal('SELECT id FROM cash_sessions WHERE organization_id = ? ORDER BY id', 'session');
    $tsession = $ordinal('SELECT id FROM table_sessions WHERE organization_id = ? ORDER BY id', 'table session');
    $purchase = $ordinal('SELECT id FROM purchases WHERE organization_id = ? ORDER BY id', 'purchase');
    $text = [];
    foreach ($q('SELECT id, reference_no FROM purchases WHERE organization_id = ? ORDER BY id') as $row) {
        $text[$row['reference_no']] = $purchase[(int)$row['id']];
    }
    foreach ($q('SELECT id, receipt_no FROM sales WHERE organization_id = ? ORDER BY id') as $row) {
        $text[$row['receipt_no']] = $sale[(int)$row['id']];
    }
    $norm = function ($value) use ($run, $today, $text) {
        if ($value === null) {
            return null;
        }
        $value = str_replace([$run, $today], ['{run}', '{today}'], strtr((string)$value, $text));
        return preg_replace('/\b(PRD|SUP|CUS|EXP)-\d{4,}\b/', '$1-####', $value);
    };
    $role = fn ($id) => $id === null ? null : ($roleByUser[(int)$id] ?? 'user?');
    $names = ['sale' => $sale, 'cash_session' => $session, 'table_session' => $tsession, 'purchase' => $purchase];
    foreach (['customer' => 'SELECT id, full_name AS name FROM customers WHERE organization_id = ?',
              'product' => 'SELECT id, name FROM products WHERE organization_id = ?',
              'category' => 'SELECT id, name FROM categories WHERE organization_id = ?'] as $type => $sql) {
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
    $saleOf = fn ($id) => $id === null ? null : ($sale[(int)$id] ?? 'sale?');
    $sessionOf = fn ($id) => $id === null ? null : ($session[(int)$id] ?? 'session?');

    $snapshot = [
        'sales' => $rows('SELECT s.id, c.full_name AS customer, s.cash_session_id, s.table_session_id IS NOT NULL AS table_bill, s.subtotal, s.discount,
                                 s.total_amount, s.amount_paid, s.credit_amount, s.status, s.sold_by, s.discount_by, s.cancelled_by,
                                 s.cancelled_at IS NOT NULL AS cancelled, s.cancel_reason
                            FROM sales s LEFT JOIN customers c ON c.id = s.customer_id WHERE s.organization_id = ? ORDER BY s.id',
            ['id' => $saleOf, 'cash_session_id' => $sessionOf, 'sold_by' => $role, 'discount_by' => $role, 'cancelled_by' => $role]),
        'sale_items' => $rows('SELECT i.sale_id, p.name AS product, u.unit_name, i.quantity, i.base_quantity, i.unit_price, i.unit_cost, i.subtotal, i.cost_total, i.line_status
                                 FROM sale_items i JOIN sales s ON s.id = i.sale_id JOIN products p ON p.id = i.product_id JOIN product_units u ON u.id = i.unit_id
                                WHERE s.organization_id = ? ORDER BY i.id',
            ['sale_id' => $saleOf]),
        'payments' => $rows('SELECT p.sale_id, p.method, p.amount, p.reference, p.received_by
                               FROM payments p JOIN sales s ON s.id = p.sale_id WHERE s.organization_id = ? ORDER BY p.id',
            ['sale_id' => $saleOf, 'received_by' => $role]),
        'stock_movements' => $rows('SELECT p.name AS product, m.movement_type, m.quantity_change, m.balance_after, m.unit_cost, m.reference_type, m.reference_id, m.reason, m.created_by
                                      FROM stock_movements m JOIN products p ON p.id = m.product_id WHERE m.organization_id = ? ORDER BY m.id',
            ['created_by' => $role, 'reference_id' => fn ($id, $row) => $row['reference_type'] === 'sale' ? $saleOf($id) : ($id === null ? null : 'ref')]),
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
        'debt_payments' => $rows('SELECT c.full_name AS customer, p.cash_session_id, p.amount, p.method, p.received_by
                                    FROM debt_payments p JOIN customers c ON c.id = p.customer_id WHERE p.organization_id = ? ORDER BY p.id',
            ['cash_session_id' => $sessionOf, 'received_by' => $role]),
        'table_sessions' => $rows('SELECT status, closed_at IS NOT NULL AS closed, closed_by, notes FROM table_sessions WHERE organization_id = ? ORDER BY id',
            ['closed_by' => $role]),
        'bar_tables' => $rows('SELECT t.code, t.status FROM bar_tables t JOIN bar_areas a ON a.id = t.area_id WHERE a.organization_id = ? ORDER BY t.id'),
    ];

    $snapshot['audit_logs'] = [];
    foreach ($q("SELECT user_id, action, entity_type, entity_id, details FROM audit_logs
                  WHERE organization_id = ? AND action NOT IN ('login', 'logout', 'organization_switched') ORDER BY id") as $row) {
        $snapshot['audit_logs'][] = [$role($row['user_id']), $row['action'], $row['entity_type'],
            $row['entity_id'] === null ? null : ($names[$row['entity_type']][(int)$row['entity_id']] ?? 'id?'), $norm($row['details'])];
    }

    return $snapshot;
}
