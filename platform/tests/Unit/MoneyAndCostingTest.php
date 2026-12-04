<?php

namespace Tests\Unit;

use App\Services\CostingService;
use App\Services\Money;
use PHPUnit\Framework\TestCase;

/**
 * Money (bcmath, no floats) and the legacy cost formulas. The randomized test
 * compares CostingService with the legacy float code (purchase_service.php)
 * on values of the stored precisions: any difference is a parity failure.
 */
class MoneyAndCostingTest extends TestCase
{
    public function test_rounding_is_half_away_from_zero_like_php_round(): void
    {
        $this->assertSame('1.01', Money::round('1.005', 2));
        $this->assertSame('-1.01', Money::round('-1.005', 2));
        $this->assertSame('5000.00', Money::round('4999.995', 2));
        $this->assertSame('0.0000', Money::round('-0.00001', 4));
        $this->assertSame('416.6667', Money::round(Money::div('5000', 12), 4));
        $this->assertSame('1000', Money::of('1e3'));
        $this->assertSame('0.5', Money::of('.5'));
        $this->assertSame('5', Money::of('+5'));
        $this->assertSame('12', Money::of(' 012.00 '));
    }

    /**
     * 6 000 vectors computed by the legacy float code on PHP 8.2.12 (the PHP
     * that serves the legacy app): tests/legacy_costing_vectors.php. Run on
     * PHP 8.4 the same float code gives different results on edge values
     * (round() lost its pre-rounding), so the reference must come from 8.2.
     * Every difference is reported, then asserted to be none.
     */
    public function test_the_cost_formulas_equal_the_legacy_php_82_results(): void
    {
        $file = dirname(__DIR__, 3).'/tests/reference/legacy_costing_vectors.json';
        $v = json_decode((string) file_get_contents($file), true);
        $this->assertSame('8.2.12', $v['php']);
        $c = new CostingService;
        $diff = [];
        foreach ($v['receipt'] as [$oldQty, $oldAvg, $addQty, $cost, $legacy]) {
            if (($got = $c->receiptAverage($oldQty, $oldAvg, $addQty, $cost)) !== $legacy) {
                $diff[] = "receipt {$oldQty} {$oldAvg} {$addQty} {$cost}: legacy {$legacy}, exact {$got}";
            }
        }
        foreach ($v['reversal'] as [$qty, $avg, $remove, $cost, $legacy]) {
            if (($got = $c->reversalAverage($qty, $avg, $remove, $cost)) !== $legacy) {
                $diff[] = "reversal {$qty} {$avg} {$remove} {$cost}: legacy {$legacy}, exact {$got}";
            }
        }
        foreach ($v['per_base'] as [$unitCost, $factor, $legacy]) {
            if (($got = $c->costPerBaseUnit($unitCost, $factor)) !== $legacy) {
                $diff[] = "per base {$unitCost}/{$factor}: legacy {$legacy}, exact {$got}";
            }
        }
        foreach ($v['line_total'] as [$units, $unitCost, $legacy]) {
            if (($got = $c->lineTotal($units, $unitCost)) !== $legacy) {
                $diff[] = "line {$units} x {$unitCost}: legacy {$legacy}, exact {$got}";
            }
        }
        $this->assertSame([], $diff, count($diff).' of 6000 legacy vectors differ');
    }
}
