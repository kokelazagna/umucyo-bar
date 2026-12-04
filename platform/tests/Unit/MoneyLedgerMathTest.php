<?php

namespace Tests\Unit;

use App\Services\CashLedger;
use App\Services\Money;
use App\Support\Debts\DebtAllocator;
use PHPUnit\Framework\TestCase;

/** Pure B6 arithmetic: oldest-first allocation, legacy number_format, and the float-vs-exact reconciliation sum. */
class MoneyLedgerMathTest extends TestCase
{
    public function test_allocation_pays_the_oldest_debt_first_and_stops_when_nothing_is_left(): void
    {
        $debts = [['id' => 1, 'paid_amount' => '0.00', 'balance' => '1000.00'], ['id' => 2, 'paid_amount' => '500.00', 'balance' => '1500.00'],
            ['id' => 3, 'paid_amount' => '0.00', 'balance' => '700.00']];
        $this->assertSame([
            ['id' => 1, 'paid_amount' => '1000.00', 'balance' => '0.00', 'status' => 'paid'],
            ['id' => 2, 'paid_amount' => '1250.00', 'balance' => '750.00', 'status' => 'partial'],
        ], DebtAllocator::allocate($debts, '1750'));
        $this->assertCount(3, DebtAllocator::allocate($debts, '3200'));
        $this->assertSame('paid', DebtAllocator::allocate($debts, '3200')[2]['status']);
        $this->assertSame([], DebtAllocator::allocate($debts, '0.004'));
    }

    public function test_rwf0_formats_like_legacy_number_format(): void
    {
        foreach (['0', '0.49', '0.5', '-0.4', '-500', '1234.5', '-1234.5', '1000000', '999.499', '12345678.9'] as $v) {
            $this->assertSame(number_format((float) $v, 0), CashLedger::rwf0($v), $v);
        }
    }

    /** Legacy sums floats then rounds to 2: for 2-decimal amounts it equals the exact sum (20,000 random sessions). */
    public function test_the_exact_expected_cash_equals_the_legacy_float_formula_on_two_decimal_amounts(): void
    {
        mt_srand(20261204);
        for ($i = 0; $i < 20000; $i++) {
            $opening = sprintf('%d.%02d', mt_rand(0, 500000), mt_rand(0, 99));
            [$fin, $fout, $ein, $eout] = [0.0, 0.0, '0', '0'];
            for ($n = mt_rand(0, 40); $n > 0; $n--) {
                $amount = sprintf('%d.%02d', mt_rand(0, 200000), mt_rand(0, 99));
                if (mt_rand(0, 1)) {
                    $fin += (float) $amount;
                    $ein = Money::add($ein, $amount);
                } else {
                    $fout += (float) $amount;
                    $eout = Money::add($eout, $amount);
                }
            }
            $legacy = number_format(round((float) $opening + $fin - $fout, 2), 2, '.', '');
            $this->assertSame($legacy, Money::round(Money::sub(Money::add($opening, $ein), $eout), 2), "vector {$i}");
        }
    }
}
