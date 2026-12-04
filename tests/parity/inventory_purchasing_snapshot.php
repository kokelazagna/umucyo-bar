<?php
// ============================================================================
// B5 parity: the normalized inventory & purchasing state of ONE organization,
// built with the same SQL for the legacy reference run and the Laravel replay.
// Shared by tests/legacy_inventory_purchasing_reference.php (mysqli) and
// platform/tests/Feature/Purchasing/InventoryPurchasingParityTest.php.
//
// Normalization: the run token becomes {run}; today's date {today}; purchase
// references PUR-YYYYMMDD-NNNN (a global daily counter) become "purchase #N"
// (N = the organization's N-th purchase); adjustment ids "adjustment #N";
// supplier codes keep their prefix; user ids become role names; every value
// is a string or null. Money and costs are compared to the last stored digit.
// ============================================================================

/**
 * @param callable(string, array): list<array<string, mixed>> $select  runs a SELECT, returns assoc rows
 * @param array<int, string> $roleByUser  user id => role name
 */
function inventory_purchasing_snapshot(callable $select, int $orgId, string $run, string $today, array $roleByUser): array
{
    $q = fn (string $sql) => array_map(fn ($row) => (array)$row, $select($sql, [$orgId]));

    $purchaseNo = $refNo = $adjustmentNo = $names = [];
    foreach ($q('SELECT id, reference_no FROM purchases WHERE organization_id = ? ORDER BY id') as $i => $row) {
        $purchaseNo[(int)$row['id']] = 'purchase #' . ($i + 1);
        $refNo[$row['reference_no']] = 'purchase #' . ($i + 1);
    }
    foreach ($q('SELECT id FROM stock_adjustments WHERE organization_id = ? ORDER BY id') as $i => $row) {
        $adjustmentNo[(int)$row['id']] = 'adjustment #' . ($i + 1);
    }
    $norm = function ($value) use ($run, $today, $refNo) {
        if ($value === null) {
            return null;
        }
        $value = strtr((string)$value, $refNo);
        $value = str_replace([$run, $today], ['{run}', '{today}'], $value);
        return preg_replace('/\b(PRD|SUP|CUS)-\d{4,}\b/', '$1-####', $value);
    };
    $role = fn ($id) => $id === null ? null : ($roleByUser[(int)$id] ?? 'user?');
    $rows = function (string $sql, array $map = []) use ($q, $norm): array {
        $out = [];
        foreach ($q($sql) as $row) {
            foreach ($row as $col => $value) {
                $row[$col] = isset($map[$col]) ? $map[$col]($value) : $norm($value);
            }
            $out[] = array_values($row);
        }
        return $out;
    };

    $snapshot = [
        'products' => $rows('SELECT name, quantity_in_stock, avg_cost, purchase_price, status FROM products WHERE organization_id = ? ORDER BY id'),
        'suppliers' => $rows('SELECT supplier_code, name, business_name, status FROM suppliers WHERE organization_id = ? ORDER BY id'),
        'purchases' => $rows("SELECT reference_no, s.name AS supplier, purchase_date, total_cost, amount_paid, balance, p.status, notes,
                                     created_by, confirmed_by, confirmed_at IS NOT NULL AS confirmed, cancelled_by, cancelled_at IS NOT NULL AS cancelled, cancel_reason
                                FROM purchases p JOIN suppliers s ON s.id = p.supplier_id
                               WHERE p.organization_id = ? ORDER BY p.id",
            ['created_by' => $role, 'confirmed_by' => $role, 'cancelled_by' => $role]),
        'purchase_items' => $rows('SELECT i.purchase_id, pr.name AS product, u.unit_name, i.quantity, i.base_quantity, i.unit_cost, i.cost_per_base_unit, i.total_cost
                                     FROM purchase_items i JOIN purchases pu ON pu.id = i.purchase_id
                                     JOIN products pr ON pr.id = i.product_id JOIN product_units u ON u.id = i.unit_id
                                    WHERE pu.organization_id = ? ORDER BY i.id',
            ['purchase_id' => fn ($id) => $purchaseNo[(int)$id] ?? 'purchase?']),
        'stock_adjustments' => $rows('SELECT a.id, p.name AS product, a.adjustment_type, a.direction, a.base_quantity, a.reason, a.adjusted_by
                                        FROM stock_adjustments a JOIN products p ON p.id = a.product_id
                                       WHERE a.organization_id = ? ORDER BY a.id',
            ['id' => fn ($id) => $adjustmentNo[(int)$id] ?? 'adjustment?', 'adjusted_by' => $role]),
    ];

    $movements = [];
    foreach ($q('SELECT p.name AS product, m.movement_type, m.quantity_change, m.balance_after, m.unit_cost, m.reference_type, m.reference_id, m.reason, m.created_by
                   FROM stock_movements m JOIN products p ON p.id = m.product_id
                  WHERE m.organization_id = ? ORDER BY m.id') as $m) {
        $ref = $m['reference_type'] === 'purchase' ? ($purchaseNo[(int)$m['reference_id']] ?? 'purchase?')
            : ($m['reference_type'] === 'adjustment' ? ($adjustmentNo[(int)$m['reference_id']] ?? 'adjustment?') : $m['reference_id']);
        $movements[] = [$norm($m['product']), $m['movement_type'], (string)$m['quantity_change'], (string)$m['balance_after'],
            (string)$m['unit_cost'], $m['reference_type'], $ref, $norm($m['reason']), $role($m['created_by'])];
    }
    $snapshot['stock_movements'] = $movements;

    // The audit trail (session events excluded): entity ids become names / purchase numbers.
    foreach (['category' => 'SELECT id, name FROM categories WHERE organization_id = ?',
              'product' => 'SELECT id, name FROM products WHERE organization_id = ?',
              'supplier' => 'SELECT id, name FROM suppliers WHERE organization_id = ?'] as $type => $sql) {
        foreach ($q($sql) as $row) {
            $names[$type][(int)$row['id']] = $norm($row['name']);
        }
    }
    $names['purchase'] = $purchaseNo;
    $snapshot['audit_logs'] = [];
    foreach ($q("SELECT user_id, action, entity_type, entity_id, details FROM audit_logs
                  WHERE organization_id = ? AND action NOT IN ('login', 'logout', 'organization_switched') ORDER BY id") as $row) {
        $snapshot['audit_logs'][] = [
            $role($row['user_id']), $row['action'], $row['entity_type'],
            $row['entity_id'] === null ? null : ($names[$row['entity_type']][(int)$row['entity_id']] ?? 'id?'),
            $norm($row['details']),
        ];
    }

    return $snapshot;
}

/** Replace {run}, {today}, {tomorrow} (Africa/Kigali) and {x256} in every string of a scenario value. */
function inventory_purchasing_fill(mixed $value, string $run, string $today, string $tomorrow): mixed
{
    if (is_array($value)) {
        return array_map(fn ($v) => inventory_purchasing_fill($v, $run, $today, $tomorrow), $value);
    }
    return is_string($value)
        ? strtr($value, ['{run}' => $run, '{today}' => $today, '{tomorrow}' => $tomorrow, '{x256}' => str_repeat('x', 256)])
        : $value;
}
