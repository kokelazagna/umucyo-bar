<?php
// ============================================================================
// B4 parity: the normalized state of ONE organization's master data, built
// with the same SQL for the legacy reference run and the Laravel replay.
// Shared by tests/legacy_master_data_reference.php (mysqli) and
// platform/tests/Feature/MasterData/MasterDataParityTest.php (Laravel DB).
//
// Normalization: the run token becomes {run}; generated codes keep their
// prefix only (PRD-####, the global sequence differs per database); ids
// become names; user ids become role names; every value is a string or null.
// ============================================================================

/**
 * @param callable(string, array): list<array<string, mixed>> $select  runs a SELECT, returns assoc rows
 * @param array<int, string> $roleByUser  user id => role name
 */
function master_data_snapshot(callable $select, int $orgId, string $run, array $roleByUser): array
{
    $norm = function ($value) use ($run) {
        if ($value === null) {
            return null;
        }
        $value = str_replace($run, '{run}', (string)$value);
        return preg_replace('/\b(PRD|SUP|CUS)-\d{4,}\b/', '$1-####', $value);
    };
    $rows = function (string $sql, array $params = []) use ($select, $norm): array {
        $out = [];
        foreach ($select($sql, $params) as $row) {
            $out[] = array_map($norm, array_values((array)$row));
        }
        return $out;
    };

    $snapshot = [
        'categories' => $rows('SELECT name, description, status FROM categories WHERE organization_id = ? ORDER BY id', [$orgId]),
        'products' => $rows('SELECT p.product_code, c.name AS category_name, p.name, p.brand, p.barcode, p.base_unit, p.purchase_price, p.avg_cost,
                                    p.selling_price, p.quantity_in_stock, p.min_stock, p.expiry_date, p.status
                               FROM products p JOIN categories c ON c.id = p.category_id
                              WHERE p.organization_id = ? ORDER BY p.id', [$orgId]),
        'product_units' => $rows('SELECT p.name, u.unit_name, u.conversion_factor, u.selling_price, u.is_base
                                    FROM product_units u JOIN products p ON p.id = u.product_id
                                   WHERE p.organization_id = ? ORDER BY p.id, u.is_base DESC, u.unit_name', [$orgId]),
        'price_history' => $rows('SELECT p.name, h.unit_name, h.conversion_factor, h.selling_price, h.previous_factor,
                                         h.previous_price, h.change_kind, h.reason, h.changed_by
                                    FROM product_price_history h JOIN products p ON p.id = h.product_id
                                   WHERE p.organization_id = ? ORDER BY h.id', [$orgId]),
        'suppliers' => $rows('SELECT supplier_code, name, business_name, phone, email, address, status
                                FROM suppliers WHERE organization_id = ? ORDER BY id', [$orgId]),
        'customers' => $rows('SELECT customer_code, full_name, phone, address, credit_limit, current_debt, status
                                FROM customers WHERE organization_id = ? ORDER BY id', [$orgId]),
    ];

    // The audit trail (session events excluded: only the Laravel replay logs in): entity ids become the entity's (final) name.
    $names = [];
    foreach (['category' => 'SELECT id, name FROM categories WHERE organization_id = ?',
              'product' => 'SELECT id, name FROM products WHERE organization_id = ?',
              'supplier' => 'SELECT id, name FROM suppliers WHERE organization_id = ?',
              'customer' => 'SELECT id, full_name AS name FROM customers WHERE organization_id = ?'] as $type => $sql) {
        foreach ($select($sql, [$orgId]) as $row) {
            $row = (array)$row;
            $names[$type][(int)$row['id']] = $norm($row['name']);
        }
    }
    $snapshot['audit_logs'] = [];
    $auditSql = "SELECT user_id, action, entity_type, entity_id, details FROM audit_logs
                  WHERE organization_id = ? AND action NOT IN ('login', 'logout', 'organization_switched') ORDER BY id";
    foreach ($select($auditSql, [$orgId]) as $row) {
        $row = (array)$row;
        $snapshot['audit_logs'][] = [
            $roleByUser[(int)$row['user_id']] ?? 'user?',
            $row['action'],
            $row['entity_type'],
            $row['entity_id'] === null ? null : ($names[$row['entity_type']][(int)$row['entity_id']] ?? 'id?'),
            $norm($row['details']),
        ];
    }
    foreach ($snapshot['price_history'] as $i => $row) {
        $snapshot['price_history'][$i][8] = $roleByUser[(int)$row[8]] ?? 'user?';
    }

    return $snapshot;
}

/** Replace {run} in every string of a scenario value. */
function master_data_fill(mixed $value, string $run): mixed
{
    if (is_array($value)) {
        return array_map(fn ($v) => master_data_fill($v, $run), $value);
    }
    return is_string($value) ? str_replace('{run}', $run, $value) : $value;
}
