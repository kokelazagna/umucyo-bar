<?php

namespace Tests\Feature\Reports;

use App\Reports\Export\CsvWriter;
use App\Reports\Export\ReportMatrix;
use App\Reports\Export\XlsxWriter;
use App\Reports\ReportCatalog;
use App\Reports\ReportPeriod;
use App\Reports\ReportRunner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\MasterData\MasterDataFixtures;
use Tests\TestCase;

/**
 * B9 benchmark (P-041, design report §6.5), on demand only:
 *   RUN_BENCHMARK=1 php artisan test --filter=ReportsBenchmarkTest
 * A disposable organization with one busy outlet's year (110,000 sales,
 * 330,000 lines, 110,000 payments) inside the test transaction (rolled back).
 * Targets: a one-year daily_sales page < 2 s, a full CSV < 30 s, PHP memory
 * < 128 MB while exporting.
 */
class ReportsBenchmarkTest extends TestCase
{
    use DatabaseTransactions, MasterDataFixtures;

    private const SALES = 110000;

    public function test_one_year_of_a_busy_outlet_meets_the_targets(): void
    {
        if (getenv('RUN_BENCHMARK') !== '1') {
            $this->markTestSkipped('Benchmark: set RUN_BENCHMARK=1 to run it.');
        }
        [$owner, $organization] = $this->actingMember('owner');
        $org = (int) $organization->id;
        $run = 'b'.substr(bin2hex(random_bytes(4)), 0, 6);
        $end = now()->format('Y-m-d');
        $from = now()->subDays(364)->format('Y-m-d');
        $category = DB::table('categories')->insertGetId(['organization_id' => $org, 'name' => "Bench {$run}", 'status' => 'active']);
        $product = DB::table('products')->insertGetId(['organization_id' => $org, 'product_code' => "BP{$run}", 'category_id' => $category,
            'name' => "Bench beer {$run}", 'base_unit' => 'bottle', 'purchase_price' => 800, 'avg_cost' => 800, 'selling_price' => 1200,
            'quantity_in_stock' => 1000, 'min_stock' => 0, 'status' => 'active']);
        $unit = DB::table('product_units')->insertGetId(['product_id' => $product, 'unit_name' => 'bottle', 'conversion_factor' => 1,
            'selling_price' => 1200, 'is_base' => 1]);

        $t = microtime(true);
        DB::statement("INSERT INTO sales (organization_id, receipt_no, sale_date, subtotal, discount, total_amount, amount_paid, credit_amount, status, sold_by)
            SELECT ?, CONCAT('B', ?, '-', seq), TIMESTAMP(DATE_SUB(?, INTERVAL (seq MOD 365) DAY), SEC_TO_TIME(28800 + (seq MOD 50000))),
                   3600, 0, 3600, 3600, 0, 'completed', ? FROM seq_1_to_".self::SALES, [$org, $run, $end, $owner->id]);
        DB::statement("INSERT INTO sale_items (sale_id, product_id, unit_id, quantity, base_quantity, unit_price, unit_cost, subtotal, cost_total, line_status)
            SELECT s.id, ?, ?, 1, 1, 1200, 800, 1200, 800, 'active' FROM sales s JOIN seq_1_to_3 WHERE s.organization_id = ?", [$product, $unit, $org]);
        DB::statement("INSERT INTO payments (sale_id, method, amount, reference, received_by, paid_at)
            SELECT s.id, 'cash', 3600, '', ?, s.sale_date FROM sales s WHERE s.organization_id = ?", [$owner->id, $org]);
        $seed = microtime(true) - $t;
        $this->assertSame(self::SALES * 3, DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')->where('sales.organization_id', $org)->count());

        $timed = function (callable $f): array {
            $t = microtime(true);
            $result = $f();

            return [microtime(true) - $t, $result];
        };
        $results = [];
        foreach (['daily_sales', 'product_sales', 'gross_profit', 'weekly_sales', 'monthly_sales'] as $slug) {
            Cache::flush();
            [$seconds, $response] = $timed(fn () => $this->nextRequest()->spa()->getJson("/api/v1/reports/{$slug}?from={$from}&to={$end}")->assertOk());
            $results["{$slug} page (HTTP)"] = sprintf('%.2f s, %s rows', $seconds, $response->json('meta.total_rows'));
            if ($slug === 'daily_sales') {
                $this->assertSame(self::SALES, $response->json('meta.total_rows'));
                $this->assertSame(number_format(self::SALES * 3600, 2, '.', ''), $response->json('totals.total'));
                $this->assertLessThan(2.0, $seconds, 'one-year daily_sales page');
            }
        }

        // where the page time goes: reading the rows (database + row arrays) vs the whole page (adds totals)
        $period = ReportPeriod::resolve('range', 'today', $from, $end);
        [$read] = $timed(function () use ($period, $org) {
            foreach (ReportCatalog::make('daily_sales', $period, $org)->rows() as $row) {
            }
        });
        [$page] = $timed(fn () => (new ReportRunner)->page(ReportCatalog::make('daily_sales', $period, $org), 1, 12));
        $results['daily_sales read rows / page'] = sprintf('%.2f s / %.2f s', $read, $page);

        // full exports through the same components the controller uses, to a file (the HTTP test client buffers the body)
        foreach (['csv', 'xlsx'] as $format) {
            memory_reset_peak_usage();
            $base = memory_get_usage();
            [$seconds, $size] = $timed(function () use ($period, $org, $format) {
                $builder = ReportCatalog::make('daily_sales', $period, $org);
                [, $finish] = (new ReportRunner)->totals($builder);
                $lines = ReportMatrix::lines($builder, $finish, 'Bench Bar', $period->label, 'Bench', now()->format('Y-m-d H:i'));
                if ($format === 'csv') {
                    $file = tempnam(sys_get_temp_dir(), 'b9b');
                    $out = fopen($file, 'wb');
                    CsvWriter::write($lines, $out);
                    fclose($out);
                } else {
                    $file = XlsxWriter::build($lines, 'Daily sales report');
                }
                $size = filesize($file);
                @unlink($file);

                return $size;
            });
            $memory = (memory_get_peak_usage() - $base) / 1048576;
            $results["daily_sales full {$format}"] = sprintf('%.2f s, %.1f MB file, %.1f MB peak PHP memory', $seconds, $size / 1048576, $memory);
            $this->assertLessThan(30.0, $seconds, "full {$format}");
            $this->assertLessThan(128.0, $memory, "{$format} memory");
        }
        Cache::flush();
        [$seconds] = $timed(fn () => $this->nextRequest()->spa()->get("/api/v1/reports/daily_sales/export?format=csv&from={$from}&to={$end}",
            ['Accept' => 'application/json'])->assertOk()->streamedContent());
        $results['daily_sales full csv (HTTP)'] = sprintf('%.2f s', $seconds);

        fwrite(STDERR, "\nB9 benchmark: seeded ".self::SALES.' sales, '.(self::SALES * 3).' lines, '.self::SALES.sprintf(" payments in %.1f s\n", $seed));
        foreach ($results as $what => $value) {
            fwrite(STDERR, sprintf("  %-32s %s\n", $what, $value));
        }
    }
}
