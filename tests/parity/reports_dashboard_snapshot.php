<?php
// ============================================================================
// B9 reports and dashboard parity (DECISIONS.md P-045, B9 design report §10).
// Shared by the legacy reference (tests/legacy_reports_dashboard_reference.php,
// PHP 8.2) and the Laravel test (ReportsDashboardParityTest, PHP 8.4):
//
// - reports_dashboard_fixture(): writes THE SAME rows on both sides in a fresh
//   organization: sales (cash, split, credit, discount, cancelled, open tab,
//   voided tab line), payments, customers and debts, purchases (pending,
//   confirmed, cancelled, part paid), suppliers, products (expired, expiring,
//   low stock, two with the same name), stock adjustments with their
//   movements, expenses, cash sessions with every transaction type. The
//   reports only READ these tables; their writers are already parity-tested
//   in B4–B8. Past rows sit on fixed dates (October–November 2026), so the
//   weekly/monthly groupings never depend on the day the test runs; "today"
//   rows feed the default periods, the snapshots and the dashboard.
// - reports_dashboard_requests(): the report calls compared.
// - reports_dashboard_norm_*(): the normalization: numbers to their column
//   scale (V1), the run token to {RUN}, dates near today to T±n, session ids
//   to ordinals, tied rows compared as unordered groups (V8, P-042).
// ============================================================================

const REPORTS_DASHBOARD_RANGE = ['2026-10-01', '2026-11-30'];

/**
 * The day the legacy reference was recorded (its `generated` field). The fixed
 * fixture dates below are labelled against it, never against the day the test
 * runs: otherwise the range end ("2026-11-30") silently changes label as the
 * clock moves past it, and the parity test fails every day. The Laravel test
 * asserts this constant still matches the fingerprint.
 */
const REPORTS_DASHBOARD_REFERENCE_DAY = '2026-12-07';

/**
 * Dates the two sides build from the run day: the dashboard's 7-day chart
 * (today − 6 … today) and the fixture's "today" rows ($t() in
 * reports_dashboard_fixture(): expiry, stock, cash, sales, expenses).
 */
const REPORTS_DASHBOARD_TODAY_OFFSETS = [-6, -5, -4, -3, -2, -1, 0, 10, 40];

/** The fixture's fixed dates (October–November 2026); one of them is never read as a "today" row. */
const REPORTS_DASHBOARD_FIXED_DATES = ['2026-10-01', '2026-10-06', '2026-11-03', '2026-11-04', '2026-11-10', '2026-11-30'];

/**
 * @param callable(string, array): int   $insert  insert one row, return its id
 * @param callable(string, array): array $rows    run a SELECT
 * @param array<string, int> $roleIds role name => roles.id ('cashier', 'stock_manager')
 */
function reports_dashboard_fixture(callable $insert, callable $rows, int $org, string $run, string $today, array $roleIds): void
{
    $t = fn (int $days, string $time = '00:00:00') => date('Y-m-d', strtotime($today . ' ' . ($days >= 0 ? '+' : '') . $days . ' day')) . ' ' . $time;
    $D1 = '2026-10-06';
    $D3 = '2026-11-03';
    $D4 = '2026-11-04';
    $D5 = '2026-11-10';

    $user = fn (string $role, string $name) => $insert('users', ['organization_id' => $org, 'role_id' => $roleIds[$role],
        'full_name' => "$name $run", 'username' => strtolower("rd_{$name}_$run"), 'email' => strtolower("rd_{$name}_$run@example.test"),
        'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'status' => 'active']);
    $seller = $user('cashier', 'Seller');
    $keeper = $user('stock_manager', 'Keeper');

    $drinks = $insert('categories', ['organization_id' => $org, 'name' => "Drinks $run", 'status' => 'active']);
    $food = $insert('categories', ['organization_id' => $org, 'name' => "Food $run", 'status' => 'active']);
    $insert('categories', ['organization_id' => $org, 'name' => "Empty $run", 'status' => 'active']);

    $product = function (string $code, int $cat, string $name, string $avg, string $price, int $qty, int $min, ?string $expiry, string $status = 'active')
        use ($insert, $org): array {
        $id = $insert('products', ['organization_id' => $org, 'product_code' => $code, 'category_id' => $cat, 'name' => $name, 'brand' => '',
            'base_unit' => 'bottle', 'purchase_price' => $avg, 'avg_cost' => $avg, 'selling_price' => $price, 'quantity_in_stock' => $qty,
            'min_stock' => $min, 'expiry_date' => $expiry, 'status' => $status]);
        $unit = $insert('product_units', ['product_id' => $id, 'unit_name' => 'bottle', 'conversion_factor' => 1, 'selling_price' => $price, 'is_base' => 1]);
        return [$id, $unit];
    };
    $A = $product("PA$run", $drinks, "Beer $run", '800.0000', '1200.00', 30, 10, null);
    $B = $product("PB$run", $drinks, "Soda $run", '300.0000', '500.00', 5, 10, substr($t(10), 0, 10));
    $C = $product("PC$run", $drinks, "Twin $run", '1000.0000', '1500.00', 2, 4, substr($t(-5), 0, 10));
    $D = $product("PD$run", $drinks, "Twin $run", '1000.0000', '1500.00', 2, 4, substr($t(0), 0, 10));
    $product("PE$run", $food, "Chips $run", '250.5555', '600.00', 0, 0, substr($t(40), 0, 10), 'inactive');

    // ---- suppliers and purchases (reports read the headers only)
    $supplier = fn (string $code, string $name) => $insert('suppliers', ['organization_id' => $org, 'supplier_code' => $code, 'name' => "$name $run",
        'phone' => '078' . strlen($name), 'status' => 'active']);
    $brew = $supplier("S1$run", 'Brew');
    $bake = $supplier("S2$run", 'Bake');
    $clear = $supplier("S3$run", 'Clear');
    $n = 0;
    $purchase = function (int $sup, string $date, string $total, string $paid, string $balance, string $status) use ($insert, $org, $run, $keeper, &$n) {
        $n++;
        $insert('purchases', ['organization_id' => $org, 'reference_no' => "PUR$run-$n", 'supplier_id' => $sup, 'purchase_date' => $date,
            'total_cost' => $total, 'amount_paid' => $paid, 'balance' => $balance, 'status' => $status, 'notes' => '', 'created_by' => $keeper]);
    };
    $purchase($brew, $D1, '24000', '10000', '14000', 'confirmed');
    $purchase($bake, $D3, '14000', '0', '14000', 'confirmed');   // same balance as Brew (tie, F9)
    $purchase($brew, $D4, '5000', '0', '0', 'pending');           // pending: in the total, balance 0 (F5)
    $purchase($clear, $D4, '9000', '0', '0', 'cancelled');
    $purchase($clear, substr($t(0), 0, 10), '3000', '3000', '0', 'confirmed');

    // ---- customers
    $customer = fn (string $code, string $name, string $limit, string $debt, string $status = 'active') => $insert('customers', ['organization_id' => $org,
        'customer_code' => $code, 'full_name' => "$name $run", 'phone' => '', 'address' => '', 'credit_limit' => $limit, 'current_debt' => $debt, 'status' => $status]);
    $alice = $customer("C1$run", 'Alice', '10000', '4000');
    $bob = $customer("C2$run", 'Bob', '0', '4000');               // same debt as Alice (tie), no limit = no flag
    $carol = $customer("C3$run", 'Carol', '1000', '2500', 'inactive'); // over the limit
    $customer("C4$run", 'Dan', '5000', '0');

    // ---- cash sessions and their movements
    $session = fn (string $opened, string $opening, string $status, ?string $closed, ?string $expected, ?string $counted) => $insert('cash_sessions', [
        'organization_id' => $org, 'opened_by' => $seller, 'closed_by' => $closed ? $seller : null, 'opened_at' => $opened, 'closed_at' => $closed,
        'opening_balance' => $opening, 'expected_closing' => $expected, 'counted_closing' => $counted,
        'variance' => $counted === null ? null : number_format((float)$counted - (float)$expected, 2, '.', ''), 'status' => $status, 'notes' => '']);
    $cs1 = $session("$D1 08:00:00", '5000', 'closed', "$D1 22:00:00", '5600.00', '5550.00');
    $cs2 = $session("$D3 08:00:00", '5600', 'closed', "$D3 22:00:00", '8000.00', '8000.00');
    $cs3 = $session($t(0, '07:00:00'), '8000', 'open', null, null, null);
    $cash = fn (int $cs, string $type, string $amount, string $at) => $insert('cash_transactions', ['organization_id' => $org, 'cash_session_id' => $cs,
        'txn_type' => $type, 'direction' => in_array($type, ['sale', 'debt_payment', 'deposit'], true) ? 'in' : 'out', 'amount' => $amount,
        'reference_type' => null, 'reference_id' => null, 'description' => $type, 'recorded_by' => $seller, 'created_at' => $at]);
    foreach ([['sale', '4800'], ['sale', '4800'], ['debt_payment', '2000'], ['deposit', '1000'], ['supplier_payment', '10000'],
              ['expense', '1500'], ['owner_withdrawal', '500']] as [$type, $amount]) {
        $cash($cs1, $type, $amount, "$D1 12:00:00");
    }
    $cash($cs2, 'sale', '3600', "$D3 15:00:00");
    $cash($cs2, 'refund', '1200', "$D3 16:00:00");
    foreach ([['sale', '2400'], ['sale', '1200'], ['debt_payment', '2000'], ['expense', '700']] as [$type, $amount]) {
        $cash($cs3, $type, $amount, $t(0, '12:00:00'));
    }

    // ---- sales: [date, customer, session, status, discount, credit, [[product, qty, price, cost, line status]], [[method, amount, ref]]]
    $r = 0;
    $sale = function (string $date, ?int $cust, ?int $cs, string $status, string $discount, string $credit, array $lines, array $pays)
        use ($insert, $org, $run, $seller, &$r): int {
        $r++;
        $subtotal = 0.0;
        foreach ($lines as $l) {
            if (($l[4] ?? 'active') === 'active') { $subtotal += $l[1] * (float)$l[2]; }
        }
        $total = $subtotal - (float)$discount;
        $paid = array_sum(array_map(fn ($p) => (float)$p[1], $pays));
        $id = $insert('sales', ['organization_id' => $org, 'receipt_no' => "RCT$run-$r", 'customer_id' => $cust, 'cash_session_id' => $cs,
            'sale_date' => $date, 'subtotal' => $subtotal, 'discount' => $discount, 'total_amount' => $total, 'amount_paid' => $paid,
            'credit_amount' => $credit, 'status' => $status, 'sold_by' => $seller]);
        foreach ($lines as $l) {
            $insert('sale_items', ['sale_id' => $id, 'product_id' => $l[0][0], 'unit_id' => $l[0][1], 'quantity' => $l[1], 'base_quantity' => $l[1],
                'unit_price' => $l[2], 'unit_cost' => $l[3], 'subtotal' => $l[1] * (float)$l[2], 'cost_total' => $l[1] * (float)$l[3],
                'line_status' => $l[4] ?? 'active']);
        }
        foreach ($pays as $p) {
            $insert('payments', ['sale_id' => $id, 'method' => $p[0], 'amount' => $p[1], 'reference' => $p[2] ?? '', 'received_by' => $seller, 'paid_at' => $date]);
        }
        return $id;
    };
    $sale("$D1 10:00:00", null, $cs1, 'completed', '0', '0', [[$A, 4, '1200', '800']], [['cash', '4800']]);
    $sale("$D1 12:00:00", null, $cs1, 'completed', '0', '0', [[$A, 4, '1200', '800']], [['cash', '4800']]);
    $carolSale = $sale("$D1 09:00:00", $carol, $cs1, 'completed', '0', '2500', [[$C, 1, '1500', '1000'], [$B, 2, '500', '300']], []);
    $alicePaid = $sale("$D1 09:30:00", $alice, $cs1, 'completed', '0', '2000', [[$B, 4, '500', '300']], []);
    $aliceSale = $sale("$D3 11:00:00", $alice, $cs2, 'completed', '600', '4000', [[$A, 3, '1200', '800'], [$B, 2, '500', '300']], []);
    $sale("$D3 15:00:00", null, $cs2, 'completed', '0', '0', [[$A, 3, '1200', '800']], [['cash', '3600']]);
    $bobSale = $sale("$D4 10:00:00", $bob, null, 'completed', '0', '6000', [[$C, 4, '1500', '1000']], []);
    $sale("$D4 18:00:00", null, null, 'cancelled', '0', '0', [[$A, 1, '1200', '800']], [['cash', '1200']]);
    $sale("$D5 20:00:00", null, null, 'completed', '0', '0', [[$B, 2, '500', '300'], [$A, 1, '1200', '800', 'void']], [['mobile_money', '1000', 'MM1']]);
    $sale("$D5 21:00:00", null, null, 'completed', '0', '0', [[$D, 1, '1500', '1000']], [['bank', '1500', 'BK1']]);
    $sale($t(0, '09:00:00'), null, $cs3, 'completed', '0', '0', [[$A, 2, '1200', '800']], [['cash', '2400']]);
    $sale($t(0, '10:30:00'), null, $cs3, 'completed', '0', '0', [[$A, 1, '1200', '800'], [$B, 1, '500', '300']], [['mobile_money', '1700', 'MM2']]);
    $sale($t(0, '11:00:00'), null, $cs3, 'completed', '0', '0', [[$A, 1, '1200', '800'], [$A, 1, '1200', '800', 'void']], [['cash', '1200']]);
    $sale($t(0, '11:30:00'), null, null, 'open', '0', '0', [[$A, 1, '1200', '800']], []);

    // ---- debts and repayments
    $debt = fn (int $cust, int $saleId, string $original, string $paid, string $balance, string $status, string $at) => $insert('customer_debts', [
        'organization_id' => $org, 'customer_id' => $cust, 'sale_id' => $saleId, 'original_amount' => $original, 'paid_amount' => $paid,
        'balance' => $balance, 'status' => $status, 'created_at' => $at]);
    $debt($carol, $carolSale, '2500', '0', '2500', 'open', "$D1 09:00:00");
    $paidDebt = $debt($alice, $alicePaid, '2000', '2000', '0', 'paid', "$D1 09:30:00");   // paid: not the oldest unpaid
    $debt($alice, $aliceSale, '4000', '0', '4000', 'open', "$D3 11:00:00");
    $bobDebt = $debt($bob, $bobSale, '6000', '2000', '4000', 'partial', "$D4 10:00:00");
    $insert('debt_payments', ['organization_id' => $org, 'customer_id' => $alice, 'customer_debt_id' => $paidDebt, 'cash_session_id' => $cs1,
        'amount' => '2000', 'method' => 'cash', 'reference' => '', 'received_by' => $seller, 'paid_at' => "$D1 12:00:00", 'notes' => '']);
    $insert('debt_payments', ['organization_id' => $org, 'customer_id' => $bob, 'customer_debt_id' => $bobDebt, 'cash_session_id' => $cs3,
        'amount' => '2000', 'method' => 'cash', 'reference' => '', 'received_by' => $seller, 'paid_at' => $t(0, '12:00:00'), 'notes' => '']);

    // ---- stock adjustments and their movements
    $adjust = function (array $p, string $type, string $direction, int $qty, ?string $cost, string $at, string $reason) use ($insert, $org, $keeper) {
        $id = $insert('stock_adjustments', ['organization_id' => $org, 'product_id' => $p[0], 'adjustment_type' => $type, 'direction' => $direction,
            'base_quantity' => $qty, 'reason' => $reason, 'adjusted_by' => $keeper, 'created_at' => $at]);
        $insert('stock_movements', ['organization_id' => $org, 'product_id' => $p[0], 'movement_type' => $type,
            'quantity_change' => $direction === 'increase' ? $qty : -$qty, 'balance_after' => 0, 'unit_cost' => $cost,
            'reference_type' => 'adjustment', 'reference_id' => $id, 'reason' => $reason, 'created_by' => $keeper, 'created_at' => $at]);
    };
    $adjust($A, 'damaged', 'decrease', 2, '800.0000', "$D3 18:00:00", 'Broken crate');
    $adjust($C, 'expired', 'decrease', 1, '1000.0000', "$D4 18:00:00", 'Out of date');
    $adjust($B, 'missing', 'decrease', 3, null, "$D5 18:00:00", 'Count');
    $adjust($A, 'returned', 'increase', 1, '800.0000', "$D5 19:00:00", 'Back');
    $adjust($B, 'damaged', 'decrease', 1, '300.0000', $t(0, '08:00:00'), 'Dropped');

    // ---- expenses
    $rent = $insert('expense_categories', ['organization_id' => $org, 'name' => "Rent $run", 'status' => 'active']);
    $power = $insert('expense_categories', ['organization_id' => $org, 'name' => "Power $run", 'status' => 'active']);
    $e = 0;
    $expense = function (int $cat, ?int $cs, string $amount, string $method, string $date) use ($insert, $org, $run, $keeper, &$e) {
        $e++;
        $insert('expenses', ['organization_id' => $org, 'expense_code' => "EXP$run-$e", 'expense_category_id' => $cat, 'cash_session_id' => $cs,
            'description' => "Expense $e", 'amount' => $amount, 'payment_method' => $method, 'expense_date' => $date, 'recorded_by' => $keeper]);
    };
    $expense($rent, $cs1, '1500', 'cash', $D1);
    $expense($power, null, '800', 'mobile_money', $D3);
    $expense($rent, null, '2000', 'bank', $D5);
    $expense($power, $cs3, '700', 'cash', substr($t(0), 0, 10));
}

/** @return list<array{0: string, 1: string|null, 2: string|null}> [slug, from, to] as typed in the request */
function reports_dashboard_requests(): array
{
    $slugs = ['daily_sales', 'weekly_sales', 'monthly_sales', 'product_sales', 'purchases', 'stock_balance', 'low_stock', 'expired',
              'damaged', 'supplier_balance', 'customer_debt', 'daily_expense', 'gross_profit', 'net_profit', 'cash_reconciliation'];
    $requests = [];
    foreach ($slugs as $slug) {
        $requests[] = [$slug, REPORTS_DASHBOARD_RANGE[0], REPORTS_DASHBOARD_RANGE[1]];
    }
    foreach (['daily_sales', 'daily_expense', 'cash_reconciliation'] as $slug) { // default period = today
        $requests[] = [$slug, null, null];
        $requests[] = [$slug, '2026-02-30', 'x'];
    }
    $requests[] = ['gross_profit', REPORTS_DASHBOARD_RANGE[1], REPORTS_DASHBOARD_RANGE[0]]; // swapped
    $requests[] = ['daily_sales', '2026-11-03', '2026-11-03'];
    $requests[] = ['net_profit', '2026-11-10', '2026-11-10'];
    return $requests;
}

/** The sort keys that can tie, per report (V8): tied rows are compared as an unordered group. */
const REPORTS_DASHBOARD_TIES = [
    'product_sales' => ['revenue'], 'stock_balance' => ['product'], 'low_stock' => ['shortfall', 'product'],
    'expired' => ['expiry'], 'supplier_balance' => ['balance'], 'customer_debt' => ['debt'],
];

/** A cell normalized to its column type: money to 2 decimals, pct to 1, int to int; text with {RUN} and T±n. */
function reports_dashboard_norm_cell($value, string $type, string $run, string $today)
{
    if ($value === null) {
        $value = '';
    }
    if ($value !== '' && is_numeric($value)) {
        if ($type === 'money') { return number_format(round((float)$value, 2), 2, '.', ''); }
        if ($type === 'pct') { return number_format(round((float)$value, 1), 1, '.', ''); }
        if ($type === 'int') { return (int)round((float)$value); }
    }
    return reports_dashboard_norm_text((string)$value, $run, $today);
}

/**
 * The run token → {RUN}; the fixture's "today" rows → T±n against the run day
 * (they move with it, because the default periods use the server's clock); every
 * other date → T±n against REPORTS_DASHBOARD_REFERENCE_DAY, so the fixed
 * October–November dates keep the labels they were recorded with. A date within
 * [reference − 8, reference + 40] → T±n, the rest is kept as it is (only the date
 * part of a datetime is replaced).
 */
function reports_dashboard_norm_text(string $text, string $run, string $today): string
{
    $text = str_replace($run, '{RUN}', $text);
    static $movedByDay = [];
    if (!isset($movedByDay[$today])) {
        $movedByDay[$today] = [];
        foreach (REPORTS_DASHBOARD_TODAY_OFFSETS as $days) {
            $date = date('Y-m-d', strtotime($today . ' ' . ($days >= 0 ? '+' : '') . $days . ' day'));
            if (!in_array($date, REPORTS_DASHBOARD_FIXED_DATES, true)) {
                $movedByDay[$today][$date] = 'T' . ($days >= 0 ? '+' : '') . $days;
            }
        }
    }
    $text = strtr($text, $movedByDay[$today]);
    return preg_replace_callback('/\b(\d{4}-\d{2}-\d{2})\b/', function ($m) {
        $days = (int)round((strtotime($m[1]) - strtotime(REPORTS_DASHBOARD_REFERENCE_DAY)) / 86400);
        return ($days >= -8 && $days <= 40) ? 'T' . ($days >= 0 ? '+' : '') . $days : $m[1];
    }, $text);
}

/**
 * One report in a comparable form: columns, normalized rows (tied groups sorted),
 * totals, summary and notes. Cash session numbers ("#123") become ordinals.
 *
 * @param array{title: string, columns: list<array>, rows: list<array>, totals: ?array, summary: list<array>, notes: list<string>} $report
 */
function reports_dashboard_norm_report(string $slug, array $report, string $run, string $today, array $sessionIds): array
{
    $types = array_column($report['columns'], 'type', 'key');
    $row = function (array $r) use ($types, $run, $today, $sessionIds) {
        $out = [];
        foreach ($types as $key => $type) {
            $v = $r[$key] ?? '';
            if ($key === 'session' && preg_match('/^#(\d+)$/', (string)$v, $m)) {
                $v = '#' . (array_search((int)$m[1], $sessionIds, true) + 1);
            }
            $out[$key] = reports_dashboard_norm_cell($v, $type, $run, $today);
        }
        if (!empty($r['_bold'])) {
            $out['_bold'] = true;
        }
        return $out;
    };
    $rows = array_map($row, $report['rows']);
    if (isset(REPORTS_DASHBOARD_TIES[$slug])) {
        $keys = REPORTS_DASHBOARD_TIES[$slug];
        $groups = [];
        foreach ($rows as $r) {
            $k = json_encode(array_map(fn ($key) => $r[$key], $keys));
            if ($groups && end($groups)[0] === $k) {
                $groups[count($groups) - 1][1][] = $r;
            } else {
                $groups[] = [$k, [$r]];
            }
        }
        $rows = [];
        foreach ($groups as [, $group]) {
            usort($group, fn ($a, $b) => strcmp(json_encode($a), json_encode($b)));
            $rows = array_merge($rows, $group);
        }
    }
    return [
        'title' => $report['title'],
        'columns' => array_map(fn ($c) => [$c['key'], $c['label'], $c['type']], $report['columns']),
        'rows' => $rows,
        'totals' => $report['totals'] === null ? null : $row($report['totals']),
        'summary' => array_map(fn ($s) => [reports_dashboard_norm_text($s[0], $run, $today), reports_dashboard_norm_cell($s[1], $s[2], $run, $today), $s[2]], $report['summary']),
        'notes' => array_map(fn ($n) => reports_dashboard_norm_text($n, $run, $today), $report['notes']),
    ];
}

/** The export lines (CSV) without the "generated by … on …" line; numeric cells to 2 decimals; "#id" sessions to ordinals. */
function reports_dashboard_norm_csv(string $csv, string $run, string $today, array $sessionIds): array
{
    if (strncmp($csv, "\xEF\xBB\xBF", 3) !== 0) {
        return ['missing BOM'];
    }
    $lines = [];
    foreach (explode("\n", rtrim(substr($csv, 3), "\n")) as $i => $line) {
        if ($i === 1) {
            $lines[] = preg_replace('/ - generated by .*$/', ' - generated by …', reports_dashboard_norm_text(str_getcsv($line, ',', '"', '\\')[0], $run, $today));
            continue;
        }
        $lines[] = array_map(fn ($cell) => is_numeric($cell) ? number_format(round((float)$cell, 2), 2, '.', '')
            : (preg_match('/^#(\d+)$/', (string)$cell, $m) ? '#' . (array_search((int)$m[1], $sessionIds, true) + 1)
            : reports_dashboard_norm_text((string)$cell, $run, $today)), $line === '' ? [] : str_getcsv($line, ',', '"', '\\'));
    }
    return $lines;
}

/**
 * The dashboard in a comparable form, from the common shape both sides build:
 * stock {products, units, value}, today (8 figures), chart [date, value, pct, label],
 * recent [[receipt, date, total, credit, status, customer]], low {count, items}, categories, cash session.
 */
function reports_dashboard_norm_dashboard(array $d, string $run, string $today): array
{
    $m = fn ($v) => number_format(round((float)$v, 2), 2, '.', '');
    $x = fn ($v) => reports_dashboard_norm_text((string)$v, $run, $today);
    return [
        'stock' => [(int)$d['stock']['products'], (int)$d['stock']['units'], $m($d['stock']['value'])],
        'today' => array_map(fn ($k) => $k === 'sales_n' ? (int)$d['today'][$k] : $m($d['today'][$k]),
            array_combine(['sales', 'sales_n', 'purchases', 'cash', 'expenses', 'gross', 'net', 'debts'], ['sales', 'sales_n', 'purchases', 'cash', 'expenses', 'gross', 'net', 'debts'])),
        'chart' => array_map(fn ($b) => [$x($b['date']), $m($b['value']), (int)$b['pct'], $b['label'] === date('D', strtotime($b['date']))], $d['chart']),
        'recent' => array_map(fn ($s) => [$x($s['receipt_no']), $x($s['sale_date']), $m($s['total_amount']), $m($s['credit_amount']), $s['status'], $x($s['customer'])], $d['recent']),
        'low' => ['count' => (int)$d['low']['count'], 'items' => array_map(fn ($p) => [$x($p['name']), (int)$p['qty'], (int)$p['min_stock'], $p['base_unit']], $d['low']['items'])],
        'categories' => array_map(fn ($c) => [$x($c['name']), (int)$c['total']], $d['categories']),
        'cash_session' => $d['cash_session'] === null ? null : $x($d['cash_session']['opened_at']),
    ];
}
