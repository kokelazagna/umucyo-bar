<?php
// ============================================================================
// B6 parity: the normalized money state of ONE organization (cash sessions,
// cash movements, expenses and their categories, customer debts and payments,
// customers' current debt, purchase payments, audit trail), built with the
// same SQL for the legacy reference run and the Laravel replay.
// Shared by tests/legacy_money_reference.php (mysqli) and
// platform/tests/Feature/Money/MoneyParityTest.php.
//
// Normalization: run token → {run}, today → {today}; records become ordinals
// of the organization ("session #N", "purchase #N", "expense #N", "sale #N");
// global codes keep their prefix (EXP-####, PUR-… → purchase #N, receipt →
// sale #N); user ids become role names; every value is a string or null.
// Money is compared to the last stored digit. Sale audit rows (B7) and
// session events are left out.
// ============================================================================

/**
 * @param callable(string, array): list<array<string, mixed>> $select
 * @param array<int, string> $roleByUser
 */
function money_snapshot(callable $select, int $orgId, string $run, string $today, array $roleByUser): array
{
    $q = fn (string $sql) => array_map(fn ($row) => (array)$row, $select($sql, [$orgId]));
    $ordinal = function (string $sql, string $label) use ($q): array {
        $map = [];
        foreach ($q($sql) as $i => $row) {
            $map[(int)$row['id']] = $label . ' #' . ($i + 1);
        }
        return $map;
    };
    $session = $ordinal('SELECT id FROM cash_sessions WHERE organization_id = ? ORDER BY id', 'session');
    $purchase = $ordinal('SELECT id FROM purchases WHERE organization_id = ? ORDER BY id', 'purchase');
    $expense = $ordinal('SELECT id FROM expenses WHERE organization_id = ? ORDER BY id', 'expense');
    $sale = $ordinal('SELECT id FROM sales WHERE organization_id = ? ORDER BY id', 'sale');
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
    $names = [];
    foreach (['customer' => 'SELECT id, full_name AS name FROM customers WHERE organization_id = ?',
              'supplier' => 'SELECT id, name FROM suppliers WHERE organization_id = ?',
              'product' => 'SELECT id, name FROM products WHERE organization_id = ?',
              'category' => 'SELECT id, name FROM categories WHERE organization_id = ?',
              'expense_category' => 'SELECT id, name FROM expense_categories WHERE organization_id = ?'] as $type => $sql) {
        foreach ($q($sql) as $row) {
            $names[$type][(int)$row['id']] = $norm($row['name']);
        }
    }
    $names['cash_session'] = $session;
    $names['purchase'] = $purchase;
    $names['expense'] = $expense;
    $names['sale'] = $sale;
    $ref = fn ($type, $id) => $id === null ? null : ($names[$type][(int)$id] ?? (string)$id);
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
    $sessionOf = fn ($id) => $id === null ? null : ($session[(int)$id] ?? 'session?');

    $snapshot = [
        'cash_sessions' => $rows('SELECT id, opening_balance, expected_closing, counted_closing, variance, status, notes, opened_by, closed_by,
                                         closed_at IS NOT NULL AS closed FROM cash_sessions WHERE organization_id = ? ORDER BY id',
            ['id' => $sessionOf, 'opened_by' => $role, 'closed_by' => $role]),
        'cash_transactions' => $rows('SELECT cash_session_id, txn_type, direction, amount, reference_type, reference_id, description, recorded_by
                                        FROM cash_transactions WHERE organization_id = ? ORDER BY id',
            ['cash_session_id' => $sessionOf, 'recorded_by' => $role,
             'reference_id' => fn ($id, $row) => $ref($row['reference_type'], $id)]),
        'expense_categories' => $rows('SELECT name, description, status FROM expense_categories WHERE organization_id = ? ORDER BY id'),
        'expenses' => $rows('SELECT e.expense_code, c.name AS category, e.cash_session_id, e.description, e.amount, e.payment_method, e.expense_date, e.recorded_by
                               FROM expenses e JOIN expense_categories c ON c.id = e.expense_category_id
                              WHERE e.organization_id = ? ORDER BY e.id',
            ['cash_session_id' => $sessionOf, 'recorded_by' => $role]),
        'customers' => $rows('SELECT customer_code, full_name, credit_limit, current_debt, status FROM customers WHERE organization_id = ? ORDER BY id'),
        'customer_debts' => $rows('SELECT c.full_name AS customer, d.sale_id, d.original_amount, d.paid_amount, d.balance, d.status
                                     FROM customer_debts d JOIN customers c ON c.id = d.customer_id
                                    WHERE d.organization_id = ? ORDER BY d.id',
            ['sale_id' => fn ($id) => $sale[(int)$id] ?? 'sale?']),
        'debt_payments' => $rows('SELECT c.full_name AS customer, p.customer_debt_id, p.cash_session_id, p.amount, p.method, p.reference, p.notes, p.received_by
                                    FROM debt_payments p JOIN customers c ON c.id = p.customer_id
                                   WHERE p.organization_id = ? ORDER BY p.id',
            ['cash_session_id' => $sessionOf, 'received_by' => $role]),
        'purchases' => $rows('SELECT reference_no, total_cost, amount_paid, balance, status FROM purchases WHERE organization_id = ? ORDER BY id'),
    ];

    $snapshot['audit_logs'] = [];
    foreach ($q("SELECT user_id, action, entity_type, entity_id, details FROM audit_logs
                  WHERE organization_id = ? AND action NOT IN ('login', 'logout', 'organization_switched', 'sale_create') ORDER BY id") as $row) {
        $snapshot['audit_logs'][] = [$role($row['user_id']), $row['action'], $row['entity_type'],
            $row['entity_id'] === null ? null : ($names[$row['entity_type']][(int)$row['entity_id']] ?? 'id?'), $norm($row['details'])];
    }

    return $snapshot;
}
