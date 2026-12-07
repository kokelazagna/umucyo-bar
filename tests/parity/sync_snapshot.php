<?php
// ============================================================================
// B10 offline sync parity (DECISIONS.md P-051, B10 design proposal §9).
// Shared by the legacy reference (tests/legacy_sync_reference.php, PHP 8.2,
// the real sync_process_one / sync_snapshot after the fixes Y1-Y3) and the
// Laravel test (SyncParityTest, /api/v1/sync/*, PHP 8.4):
//
// - sync_fixture(): writes THE SAME rows on both sides in a fresh
//   organization: products (two sellable, one inactive) with bottle and
//   crate units and stock, customers, expense categories, an open cash
//   session, an area with two tables and two open tabs.
// - sync_items(): the queued items, each pushed alone (as offline.js does),
//   with every accepted path, every offline refusal, the role refusals (Y1),
//   a duplicate, a rejected key retried (Y2), a new expense category (Y3).
//   Placeholders ({product:...}, {tab:n}, {item:tab:n}, ...) are resolved
//   on each side right before the push, so the payloads carry real ids.
// - sync_state() / sync_norm_*(): the end state and the results with ids,
//   receipts, codes and users replaced by stable names or ordinals.
// ============================================================================

const SYNC_CREATED_AT = '2026-12-07T08:00:00.000Z';

/**
 * @param callable(string, array): int $insert insert one row, return its id
 * @param array<string, int> $users role => users.id (owner, manager, cashier, stock_manager)
 */
function sync_fixture(callable $insert, int $org, string $run, array $users): void
{
    $drinks = $insert('categories', ['organization_id' => $org, 'name' => "Drinks $run", 'status' => 'active']);
    $product = function (string $code, string $name, string $avg, string $price, int $stock, string $status, ?array $crate) use ($insert, $org, $drinks): void {
        $id = $insert('products', ['organization_id' => $org, 'product_code' => $code, 'category_id' => $drinks, 'name' => $name, 'brand' => 'Brand',
            'barcode' => null, 'base_unit' => 'bottle', 'purchase_price' => $avg, 'avg_cost' => $avg, 'selling_price' => $price,
            'quantity_in_stock' => $stock, 'min_stock' => 0, 'expiry_date' => null, 'status' => $status]);
        $insert('product_units', ['product_id' => $id, 'unit_name' => 'bottle', 'conversion_factor' => 1, 'selling_price' => $price, 'is_base' => 1]);
        if ($crate !== null) {
            $insert('product_units', ['product_id' => $id, 'unit_name' => 'crate', 'conversion_factor' => $crate[0], 'selling_price' => $crate[1], 'is_base' => 0]);
        }
    };
    $product("SB$run", "Beer $run", '600.0000', '1000.00', 40, 'active', [12, '11000.00']);
    $product("SS$run", "Soda $run", '300.0000', '500.00', 3, 'active', null);
    $product("SO$run", "Old $run", '500.0000', '800.00', 10, 'inactive', null);

    $insert('customers', ['organization_id' => $org, 'customer_code' => "CA$run", 'full_name' => "Alice $run", 'phone' => '0788000001', 'address' => '',
        'credit_limit' => '10000.00', 'current_debt' => '0.00', 'status' => 'active']);
    $insert('customers', ['organization_id' => $org, 'customer_code' => "CZ$run", 'full_name' => "Zed $run", 'phone' => '', 'address' => '',
        'credit_limit' => '0.00', 'current_debt' => '0.00', 'status' => 'inactive']);
    $insert('expense_categories', ['organization_id' => $org, 'name' => "Repairs $run", 'description' => '', 'status' => 'active']);
    $insert('expense_categories', ['organization_id' => $org, 'name' => "Fuel $run", 'description' => '', 'status' => 'active']);

    $insert('cash_sessions', ['organization_id' => $org, 'opened_by' => $users['cashier'], 'opening_balance' => '5000.00', 'status' => 'open', 'notes' => '']);

    $area = $insert('bar_areas', ['organization_id' => $org, 'name' => "Terrace $run", 'sort_order' => 1, 'active' => 1]);
    foreach (['1', '2'] as $n) {
        $table = $insert('bar_tables', ['code' => "T$n$run", 'area_id' => $area, 'capacity' => 4, 'status' => 'occupied', 'active' => 1, 'floor_position' => '']);
        $insert('table_sessions', ['organization_id' => $org, 'table_id' => $table, 'opened_by' => $users['cashier'], 'status' => 'open', 'notes' => '']);
    }
}

/**
 * The queued items, in push order: [as role, key label, type, payload].
 * A key label is the client_id "{run}-<label>"; a literal client_id starts with "=".
 *
 * @return list<array{0: string, 1: string, 2: string, 3: array}>
 */
function sync_items(): array
{
    $beer = ['product_id' => '{product:Beer}', 'unit_id' => '{unit:Beer:bottle}'];
    $sale = fn (array $lines, array $payments, array $extra = []) => array_merge(['items' => $lines, 'payments' => $payments, 'discount' => 0, 'customer_id' => 0], $extra);
    $cash = fn ($amount) => ['method' => 'cash', 'amount' => $amount, 'reference' => ''];
    $expense = fn (array $over) => array_merge(['category_id' => '{category:Repairs}', 'description' => 'Fix tap {run}', 'amount' => '700',
        'payment_method' => 'cash', 'expense_date' => '{today}'], $over);

    return [
        ['owner', 'k01', 'pos_sale', $sale([$beer + ['quantity' => 2]], [$cash(2000)])],
        ['cashier', 'k02', 'pos_sale', $sale([$beer + ['quantity' => 1]], [$cash(500), ['method' => 'mobile_money', 'amount' => 500, 'reference' => 'MM1']])],
        ['cashier', 'k03', 'pos_sale', $sale([$beer + ['quantity' => 1]], [$cash(900)], ['discount' => 100])],
        ['manager', 'k04', 'pos_sale', $sale([$beer + ['quantity' => 2]], [$cash(1800)], ['discount' => 200])],
        ['cashier', 'k05', 'pos_sale', $sale([$beer + ['quantity' => 1]], [['method' => 'bank', 'amount' => 1000, 'reference' => 'B1']])],
        ['cashier', 'k06', 'pos_sale', $sale([$beer + ['quantity' => 1]], [['method' => 'cheque', 'amount' => 1000, 'reference' => '']])],
        ['cashier', 'k07', 'pos_sale', $sale([], [$cash(1000)])],
        ['cashier', 'k08', 'pos_sale', $sale([$beer + ['quantity' => 1]], [])],
        ['cashier', 'k09', 'pos_sale', $sale([$beer + ['quantity' => 1]], [$cash(1000)], ['customer_id' => '{customer:Alice}'])],
        ['cashier', 'k10', 'pos_sale', $sale([['product_id' => '{product:Soda}', 'unit_id' => '{unit:Soda:bottle}', 'quantity' => 5]], [$cash(2500)])],
        ['cashier', 'k11', 'pos_sale', $sale([$beer + ['quantity' => 1]], [$cash(500)])],
        ['cashier', 'k12', 'pos_sale', $sale([$beer + ['quantity' => 1]], [$cash(1500)])],
        ['stock_manager', 'k13', 'pos_sale', $sale([$beer + ['quantity' => 1]], [$cash(1000)])],
        ['cashier', '=bad key!', 'pos_sale', $sale([$beer + ['quantity' => 1]], [$cash(1000)])],
        ['cashier', 'k15', 'stock_adjust', ['product_id' => '{product:Beer}']],
        ['cashier', 'k02', 'pos_sale', $sale([$beer + ['quantity' => 1]], [$cash(500), ['method' => 'mobile_money', 'amount' => 500, 'reference' => 'MM1']])],
        ['cashier', 'k07', 'pos_sale', $sale([$beer + ['quantity' => 1]], [$cash(1000)])],                       // Y2: the rejected key runs again
        ['cashier', 'k18', 'table_draft_add', ['session_id' => '{tab:1}', 'product_id' => '{product:Beer}', 'unit_id' => '{unit:Beer:bottle}', 'quantity' => '3']],
        ['cashier', 'k19', 'table_draft_add', ['session_id' => '{tab:1}', 'product_id' => '{product:Soda}', 'unit_id' => '{unit:Soda:bottle}', 'quantity' => '1']],
        ['cashier', 'k20', 'table_draft_update', ['session_id' => '{tab:1}', 'item_id' => '{item:1:2}', 'quantity' => '2']],
        ['cashier', 'k21', 'table_draft_update', ['session_id' => '{tab:1}', 'item_id' => '{item:1:1}', 'quantity' => '0']],
        ['cashier', 'k22', 'table_draft_add', ['session_id' => '{tab:1}', 'product_id' => '{product:Beer}', 'unit_id' => '{unit:Beer:bottle}', 'quantity' => '2']],
        ['cashier', 'k23', 'table_serve', ['session_id' => '{tab:1}']],
        ['cashier', 'k24', 'table_draft_update', ['session_id' => '{tab:1}', 'item_id' => '{item:1:1}', 'quantity' => '1']],
        ['stock_manager', 'k25', 'table_serve', ['session_id' => '{tab:2}']],
        ['cashier', 'k26', 'table_serve', ['session_id' => '{tab:2}']],
        ['cashier', 'k27', 'table_settle', ['session_id' => '{tab:1}', 'payments' => [['method' => 'bank', 'amount' => 3000, 'reference' => '']], 'customer_id' => 0, 'discount' => 0]],
        ['cashier', 'k28', 'table_settle', ['session_id' => '{tab:1}', 'payments' => [$cash(1000)], 'customer_id' => '{customer:Alice}', 'discount' => 0]],
        ['cashier', 'k29', 'table_settle', ['session_id' => '{tab:1}', 'payments' => [], 'customer_id' => 0, 'discount' => 0]],
        ['cashier', 'k30', 'table_settle', ['session_id' => '{tab:1}', 'payments' => [$cash(1000)], 'customer_id' => 0, 'discount' => 300]],
        ['manager', 'k31', 'table_settle', ['session_id' => '{tab:1}', 'payments' => [$cash(1900)], 'customer_id' => 0, 'discount' => 100]],
        ['cashier', 'k32', 'table_settle', ['session_id' => '{tab:1}', 'payments' => [$cash(100)], 'customer_id' => 0, 'discount' => 0]],
        ['manager', 'k33', 'expense_create', $expense([])],
        ['cashier', 'k34', 'expense_create', $expense([])],
        ['manager', 'k35', 'expense_create', $expense(['payment_method' => 'bank'])],
        ['manager', 'k36', 'expense_create', $expense(['payment_method' => 'cheque'])],
        ['manager', 'k37', 'expense_create', $expense(['category_id' => '999999999'])],
        ['manager', 'k38', 'expense_create', $expense(['expense_date' => 'yesterday'])],
        ['manager', 'k39', 'expense_create', $expense(['amount' => '0'])],
        ['manager', 'k40', 'expense_create', ['new_category' => 'Transport {run}', 'description' => 'Moto {run}', 'amount' => '400',
            'payment_method' => 'mobile_money', 'expense_date' => '{today}']],
        ['manager', 'k41', 'expense_create', ['new_category' => 'x', 'description' => 'Short {run}', 'amount' => '400',
            'payment_method' => 'mobile_money', 'expense_date' => '{today}']],
        ['owner', 'k42', 'expense_create', $expense(['amount' => '99999999'])],
        ['manager', 'k43', 'table_draft_add', ['session_id' => '{tab:2}', 'product_id' => '{product:Old}', 'unit_id' => '{unit:Old:bottle}', 'quantity' => '1']],
        ['manager', 'k44', 'table_draft_add', ['session_id' => '999999999', 'product_id' => '{product:Beer}', 'unit_id' => '{unit:Beer:bottle}', 'quantity' => '1']],
        ['stock_manager', 'k13', 'pos_sale', $sale([$beer + ['quantity' => 1]], [$cash(1000)])],               // Y2: refused again, stays rejected
        ['cashier', 'k46', 'pos_sale', $sale([['product_id' => '{product:Beer}', 'unit_id' => '{unit:Beer:crate}', 'quantity' => 1]], [$cash(11000)])],
    ];
}

function sync_client_id(string $label, string $run): string
{
    return str_starts_with($label, '=') ? substr($label, 1) : "$run-$label";
}

/**
 * Replaces the placeholders of a payload with the ids of this side.
 *
 * @param callable(string, array): array $rows run a SELECT
 */
function sync_resolve(array $payload, callable $rows, int $org, string $run, string $today): array
{
    $one = function (string $sql, array $p) use ($rows): int {
        $r = $rows($sql, $p);
        if (!$r) {
            throw new RuntimeException('Placeholder not found: ' . $sql . ' ' . json_encode($p));
        }
        return (int)array_values($r[0])[0];
    };
    $tab = fn (int $n) => $one('SELECT id FROM table_sessions WHERE organization_id = ? ORDER BY id LIMIT 1 OFFSET ' . ($n - 1), [$org]);
    $walk = function ($value) use (&$walk, $one, $tab, $org, $run, $today) {
        if (is_array($value)) {
            return array_map($walk, $value);
        }
        if (!is_string($value)) {
            return $value;
        }
        if (preg_match('/^\{product:(\w+)\}$/', $value, $m)) {
            return $one('SELECT id FROM products WHERE organization_id = ? AND name = ?', [$org, "{$m[1]} $run"]);
        }
        if (preg_match('/^\{unit:(\w+):(\w+)\}$/', $value, $m)) {
            return $one('SELECT u.id FROM product_units u JOIN products p ON p.id = u.product_id WHERE p.organization_id = ? AND p.name = ? AND u.unit_name = ?',
                [$org, "{$m[1]} $run", $m[2]]);
        }
        if (preg_match('/^\{customer:(\w+)\}$/', $value, $m)) {
            return $one('SELECT id FROM customers WHERE organization_id = ? AND full_name = ?', [$org, "{$m[1]} $run"]);
        }
        if (preg_match('/^\{category:(\w+)\}$/', $value, $m)) {
            return (string)$one('SELECT id FROM expense_categories WHERE organization_id = ? AND name = ?', [$org, "{$m[1]} $run"]);
        }
        if (preg_match('/^\{tab:(\d+)\}$/', $value, $m)) {
            return (string)$tab((int)$m[1]);
        }
        if (preg_match('/^\{item:(\d+):(\d+)\}$/', $value, $m)) {
            return (string)$one('SELECT oi.id FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.table_session_id = ? ORDER BY oi.id LIMIT 1 OFFSET ' . ((int)$m[2] - 1),
                [$tab((int)$m[1])]);
        }
        return str_replace(['{run}', '{today}'], [$run, $today], $value);
    };
    return $walk($payload);
}

/**
 * Stable names for the ids of this side, read once after the last push.
 *
 * @param callable(string, array): array $rows
 * @param array<string, int> $users
 * @return array{users: array<int, string>, sales: array<int, string>, receipts: array<string, string>, tabs: array<int, string>, expenses: array<int, string>}
 */
function sync_maps(callable $rows, int $org, array $users): array
{
    $sales = $receipts = $tabs = $expenses = [];
    foreach ($rows('SELECT id, receipt_no FROM sales WHERE organization_id = ? ORDER BY id', [$org]) as $i => $r) {
        $sales[(int)$r['id']] = 'sale' . ($i + 1);
        $receipts[(string)$r['receipt_no']] = 'RECEIPT' . ($i + 1);
    }
    foreach ($rows('SELECT id FROM table_sessions WHERE organization_id = ? ORDER BY id', [$org]) as $i => $r) {
        $tabs[(int)$r['id']] = 'tab' . ($i + 1);
    }
    foreach ($rows('SELECT id FROM expenses WHERE organization_id = ? ORDER BY id', [$org]) as $i => $r) {
        $expenses[(int)$r['id']] = 'expense' . ($i + 1);
    }
    return ['users' => array_flip(array_map('intval', $users)), 'sales' => $sales, 'receipts' => $receipts, 'tabs' => $tabs, 'expenses' => $expenses];
}

function sync_norm_text(?string $text, string $run, array $maps): ?string
{
    if ($text === null) {
        return null;
    }
    $text = strtr($text, $maps['receipts']);
    $text = preg_replace('/\bEXP[\w-]*\d+\b/', '{EXP}', $text);
    $text = preg_replace('/\(round #\d+\)/', '(round #{ID})', $text);
    return str_replace($run, '{RUN}', $text);
}

/**
 * One push result with stable names. Order-item references are numbered in
 * the order they first appear ($seen), sales and expenses by id order.
 */
function sync_norm_result(array $result, string $run, array $maps, array &$seen): array
{
    $ref = function (?string $type, $id) use ($maps, &$seen): ?string {
        if ($type === null || $id === null) {
            return null;
        }
        $id = (int)$id;
        if ($type === 'sale') {
            return $maps['sales'][$id] ?? 'sale?';
        }
        if ($type === 'expense') {
            return $maps['expenses'][$id] ?? 'expense?';
        }
        $seen[$type] ??= [];
        if (!in_array($id, $seen[$type], true)) {
            $seen[$type][] = $id;
        }
        return $type . (array_search($id, $seen[$type], true) + 1);
    };
    $out = [
        'status' => (string)$result['status'],
        'client_id' => sync_norm_text((string)$result['client_id'], $run, $maps),
        'message' => sync_norm_text((string)$result['message'], $run, $maps),
    ];
    if (isset($result['ref'])) {
        $out['ref'] = [
            'ref_type' => $result['ref']['ref_type'],
            'ref' => $ref($result['ref']['ref_type'], $result['ref']['ref_id']),
            'message' => sync_norm_text((string)$result['ref']['message'], $run, $maps),
        ];
    }
    return $out;
}

/** The sync/data snapshot without ids and times; numbers keep their JSON type (P-046). */
function sync_norm_snapshot(array $s, string $run): array
{
    $r = fn ($v) => is_string($v) ? str_replace($run, '{RUN}', $v) : $v;
    return [
        'products' => array_map(fn ($p) => [
            'code' => $r($p['code']), 'name' => $r($p['name']), 'brand' => $p['brand'], 'barcode' => $p['barcode'], 'base_unit' => $p['base_unit'],
            'category' => $r($p['category']), 'stock' => $p['stock'],
            'units' => array_map(fn ($u) => ['name' => $u['name'], 'factor' => $u['factor'], 'price' => $u['price']], $p['units']),
        ], $s['products']),
        'categories' => array_map(fn ($c) => $r($c['name']), $s['categories']),
        'customers' => array_map(fn ($c) => ['code' => $r($c['code']), 'name' => $r($c['name']), 'phone' => $c['phone'], 'limit' => $c['limit'], 'debt' => $c['debt']],
            $s['customers']),
        'expense_categories' => array_map(fn ($c) => $r($c['name']), $s['expense_categories']),
        'cash_session' => $s['cash_session'] === null ? null : ['expected' => $s['cash_session']['expected'], 'has_opened_at' => $s['cash_session']['opened_at'] !== ''],
        'keys' => array_keys($s),
    ];
}

/**
 * The end state of the organization, every value as a string (or null).
 *
 * @param callable(string, array): array $rows
 */
function sync_state(callable $rows, int $org, string $run, string $today, array $maps): array
{
    $u = fn ($id) => $id === null ? null : ($maps['users'][(int)$id] ?? 'user?');
    $s = fn ($v) => $v === null ? null : (string)$v;
    $t = fn ($v) => sync_norm_text($v === null ? null : (string)$v, $run, $maps);
    $tab = fn ($id) => $id === null ? null : ($maps['tabs'][(int)$id] ?? 'tab?');
    $state = [];

    foreach ($rows('SELECT s.*, c.full_name AS customer FROM sales s LEFT JOIN customers c ON c.id = s.customer_id WHERE s.organization_id = ? ORDER BY s.id', [$org]) as $r) {
        $state['sales'][] = [$t($r['receipt_no']), $tab($r['table_session_id']), $t($r['customer']), $r['cash_session_id'] === null ? null : 'session',
            $s($r['subtotal']), $s($r['discount']), $s($r['total_amount']), $s($r['amount_paid']), $s($r['credit_amount']), $s($r['status']),
            $u($r['sold_by']), $u($r['discount_by']), substr((string)$r['sale_date'], 0, 10) === $today ? 'today' : 'other'];
    }
    foreach ($rows('SELECT si.*, s.receipt_no, p.name AS product, pu.unit_name FROM sale_items si JOIN sales s ON s.id = si.sale_id JOIN products p ON p.id = si.product_id
                    JOIN product_units pu ON pu.id = si.unit_id WHERE s.organization_id = ? ORDER BY si.id', [$org]) as $r) {
        $state['sale_items'][] = [$t($r['receipt_no']), $t($r['product']), $s($r['unit_name']), $s($r['quantity']), $s($r['base_quantity']), $s($r['unit_price']),
            $s($r['unit_cost']), $s($r['subtotal']), $s($r['cost_total']), $s($r['line_status']), $r['order_item_id'] === null ? null : 'item'];
    }
    foreach ($rows('SELECT pa.*, s.receipt_no FROM payments pa JOIN sales s ON s.id = pa.sale_id WHERE s.organization_id = ? ORDER BY pa.id', [$org]) as $r) {
        $state['payments'][] = [$t($r['receipt_no']), $s($r['method']), $s($r['amount']), $s($r['reference']), $u($r['received_by'])];
    }
    foreach ($rows('SELECT name, quantity_in_stock, avg_cost, status FROM products WHERE organization_id = ? ORDER BY id', [$org]) as $r) {
        $state['products'][] = [$t($r['name']), $s($r['quantity_in_stock']), $s($r['avg_cost']), $s($r['status'])];
    }
    foreach ($rows('SELECT m.*, p.name AS product FROM stock_movements m JOIN products p ON p.id = m.product_id WHERE m.organization_id = ? ORDER BY m.id', [$org]) as $r) {
        $state['stock_movements'][] = [$t($r['product']), $s($r['movement_type']), $s($r['quantity_change']), $s($r['balance_after']), $s($r['unit_cost']),
            $s($r['reference_type']), $r['reference_type'] === 'sale' ? ($maps['sales'][(int)$r['reference_id']] ?? '?') : null, $t($r['reason']), $u($r['created_by'])];
    }
    foreach ($rows('SELECT * FROM cash_transactions WHERE organization_id = ? ORDER BY id', [$org]) as $r) {
        $refId = $r['reference_id'] === null ? null : (int)$r['reference_id'];
        $ref = $r['reference_type'] === 'sale' ? ($maps['sales'][$refId] ?? '?') : ($r['reference_type'] === 'expense' ? ($maps['expenses'][$refId] ?? '?') : null);
        $state['cash'][] = [$s($r['txn_type']), $s($r['direction']), $s($r['amount']), $s($r['reference_type']), $ref, $t($r['description']), $u($r['recorded_by'])];
    }
    foreach ($rows('SELECT e.*, c.name AS category FROM expenses e JOIN expense_categories c ON c.id = e.expense_category_id WHERE e.organization_id = ? ORDER BY e.id', [$org]) as $r) {
        $state['expenses'][] = [$t($r['category']), $t($r['description']), $s($r['amount']), $s($r['payment_method']), $r['expense_date'] === $today ? 'today' : $s($r['expense_date']),
            $r['cash_session_id'] === null ? null : 'session', $u($r['recorded_by'])];
    }
    foreach ($rows('SELECT name, status FROM expense_categories WHERE organization_id = ? ORDER BY id', [$org]) as $r) {
        $state['expense_categories'][] = [$t($r['name']), $s($r['status'])];
    }
    foreach ($rows('SELECT full_name, current_debt FROM customers WHERE organization_id = ? ORDER BY id', [$org]) as $r) {
        $state['customers'][] = [$t($r['full_name']), $s($r['current_debt'])];
    }
    foreach ($rows('SELECT * FROM orders WHERE organization_id = ? ORDER BY id', [$org]) as $r) {
        $state['orders'][] = [$tab($r['table_session_id']), $s($r['sales_channel']), $s($r['state']), $u($r['created_by'])];
    }
    foreach ($rows('SELECT oi.*, o.table_session_id, p.name AS product, pu.unit_name FROM order_items oi JOIN orders o ON o.id = oi.order_id
                    JOIN products p ON p.id = oi.product_id JOIN product_units pu ON pu.id = oi.unit_id WHERE oi.organization_id = ? ORDER BY oi.id', [$org]) as $r) {
        $state['order_items'][] = [$tab($r['table_session_id']), $t($r['product']), $s($r['unit_name']), $s($r['quantity']), $s($r['base_quantity']),
            $s($r['conversion_factor_snapshot']), $s($r['unit_price_snapshot']), $s($r['unit_cost_snapshot']), $s($r['state']), $u($r['served_by'])];
    }
    foreach ($rows('SELECT ts.status, ts.closed_by, bt.code, bt.status AS table_status FROM table_sessions ts JOIN bar_tables bt ON bt.id = ts.table_id
                    WHERE ts.organization_id = ? ORDER BY ts.id', [$org]) as $r) {
        $state['tabs'][] = [$t($r['code']), $s($r['status']), $u($r['closed_by']), $s($r['table_status'])];
    }
    foreach ($rows('SELECT * FROM cash_sessions WHERE organization_id = ? ORDER BY id', [$org]) as $r) {
        $state['cash_sessions'][] = [$s($r['status']), $s($r['opening_balance']), $s($r['expected_closing'])];
    }
    foreach ($rows('SELECT * FROM sync_log WHERE organization_id = ? ORDER BY id', [$org]) as $r) {
        $refId = $r['result_ref_id'] === null ? null : (int)$r['result_ref_id'];
        $ref = $r['result_ref_type'] === 'sale' ? ($maps['sales'][$refId] ?? '?') : ($r['result_ref_type'] === 'expense' ? ($maps['expenses'][$refId] ?? '?')
            : ($refId === null ? null : 'item'));
        $state['sync_log'][] = [$t($r['client_id']), $u($r['user_id']), $s($r['action_type']), $s($r['status']), $t($r['message']), $s($r['result_ref_type']), $ref,
            $s($r['client_created_at'])];
    }
    // login/logout rows come from the test harness (the Laravel side signs in per role), not from sync
    foreach ($rows("SELECT action, entity_type, details, user_id FROM audit_logs WHERE organization_id = ? AND action NOT IN ('login', 'logout') ORDER BY id", [$org]) as $r) {
        $state['audit'][] = [$s($r['action']), $s($r['entity_type']), $t($r['details']), $u($r['user_id'])];
    }
    return $state;
}
