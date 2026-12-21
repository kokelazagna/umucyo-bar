<?php

namespace Tests\Feature\Reports;

use App\Models\Sale;
use App\Support\Dashboard\DashboardData;
use App\Support\Sales\ReceiptNumbers;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Sales\SalesFixtures;
use Tests\TestCase;

/** Performance P1: faster reading must not change a figure, and a taken receipt number must not refuse a sale. */
class PerformanceP1Test extends TestCase
{
    use DatabaseTransactions, SalesFixtures;

    private function sale(int $org, int $user, string $at, string $total): int
    {
        $id = DB::table('sales')->insertGetId(['organization_id' => $org, 'receipt_no' => 'P1-'.$this->token(), 'sale_date' => $at, 'subtotal' => $total,
            'total_amount' => $total, 'amount_paid' => $total, 'credit_amount' => 0, 'status' => 'completed', 'sold_by' => $user]);
        DB::table('payments')->insert(['sale_id' => $id, 'method' => 'cash', 'amount' => $total, 'received_by' => $user, 'paid_at' => $at]);

        return $id;
    }

    public function test_a_day_runs_from_midnight_to_the_last_second(): void
    {
        [$owner, $org] = $this->actingMember('owner');
        foreach (['2026-03-09 23:59:59' => '1', '2026-03-10 00:00:00' => '10', '2026-03-10 23:59:59' => '100', '2026-03-11 00:00:00' => '1000'] as $at => $total) {
            $this->sale($org->id, $owner->id, $at, $total);
        }
        $data = new DashboardData($org->id);
        $day = $data->figures('2026-03-10', '2026-03-10');
        $this->assertSame(['110.00', 2, '110.00'], [$day['sales'], $day['sales_n'], $day['cash']]);
        $this->assertSame('1111.00', $data->figures('2026-03-09', '2026-03-11')['sales']);
        // Short period (date index) and long period: the same rows, in id order.
        foreach (['2026-03-11' => 4, '2026-06-30' => 4] as $to => $rows) {
            $report = $this->nextRequest()->spa()->getJson('/api/v1/reports/daily_sales?from=2026-03-09&to='.$to)->assertOk();
            $this->assertSame(['1.00', '10.00', '100.00', '1000.00'], array_column($report->json('rows'), 'total'));
            $this->assertSame($rows, $report->json('meta.total_rows'));
        }
    }

    public function test_a_taken_receipt_number_goes_on_with_the_next_one(): void
    {
        [$owner, $org] = $this->actingMember('owner');
        $other = $this->member('owner')[0]->organization; // another bar that took the numbers first
        TenantContext::current()->set($org->id);
        $tried = [];
        $sale = ReceiptNumbers::issue(function (string $number) use (&$tried, $other, $owner): Sale {
            $tried[] = $number;
            if (count($tried) <= 5) { // more often than the three attempts of before
                DB::table('sales')->insert(['organization_id' => $other->id, 'receipt_no' => $number, 'status' => 'completed', 'sold_by' => $owner->id]);
            }

            return Sale::create(['receipt_no' => $number, 'subtotal' => '1', 'discount' => '0', 'total_amount' => '1', 'amount_paid' => '1',
                'credit_amount' => '0', 'status' => 'completed', 'sold_by' => $owner->id]);
        });
        $first = (int) substr($tried[0], 13);
        $this->assertSame(range($first, $first + 5), array_map(fn (string $n) => (int) substr($n, 13), $tried), 'no number is skipped');
        $this->assertSame($tried[5], $sale->receipt_no);
        $this->assertSame($org->id, (int) $sale->organization_id);
    }

    public function test_movements_keep_their_order_total_and_bar(): void
    {
        $this->actingMember('manager');
        [$foreign] = $this->stockedProduct(24);
        [, $mine] = $this->actingMember('manager');
        [$a] = $this->stockedProduct(24);
        [$b] = $this->stockedProduct(48);
        $expected = DB::table('stock_movements')->where('organization_id', $mine->id)->orderByDesc('id')->pluck('id')->all();
        $this->assertGreaterThanOrEqual(2, count($expected));
        $today = now()->format('Y-m-d');
        foreach (['', "from={$today}&to={$today}", 'type=purchase', 'q=purchase'] as $query) {
            $r = $this->nextRequest()->spa()->getJson('/api/v1/stock/movements?per_page=50&'.$query)->assertOk();
            $this->assertSame($expected, array_column($r->json('data'), 'id'), $query);
            $this->assertSame(count($expected), $r->json('meta.total'), $query);
            $this->assertNotContains($foreign, array_column($r->json('data'), 'product_id'));
        }
        $one = $this->nextRequest()->spa()->getJson("/api/v1/stock/movements?product={$a}")->assertOk();
        $this->assertSame([$a], array_values(array_unique(array_column($one->json('data'), 'product_id'))));
        $this->assertSame(count($one->json('data')), $one->json('meta.total'));
        $this->nextRequest()->spa()->getJson("/api/v1/stock/movements?product={$foreign}")->assertOk()->assertJsonPath('meta.total', 0);
    }
}
