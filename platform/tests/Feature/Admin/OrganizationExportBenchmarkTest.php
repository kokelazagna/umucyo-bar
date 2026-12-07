<?php

namespace Tests\Feature\Admin;

use App\Support\Admin\OrganizationExport;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

/**
 * B11 export benchmark (P-053), on demand only:
 *   RUN_BENCHMARK=1 php artisan test --filter=OrganizationExportBenchmarkTest
 * The B9 benchmark year of a busy outlet (110,000 sales, 330,000 lines,
 * 110,000 payments) inside the test transaction (rolled back).
 * Targets: the whole organization export in at most 60 s and 256 MB of PHP memory.
 */
class OrganizationExportBenchmarkTest extends TestCase
{
    use AdminFixtures, DatabaseTransactions;

    private const SALES = 110000;

    public function test_one_year_of_a_busy_outlet_exports_within_the_targets(): void
    {
        if (getenv('RUN_BENCHMARK') !== '1') {
            $this->markTestSkipped('Benchmark: set RUN_BENCHMARK=1 to run it.');
        }
        [$owner, $organization] = $this->actingMember('owner');
        $org = (int) $organization->id;
        $run = 'e'.substr(bin2hex(random_bytes(4)), 0, 6);
        $end = now()->format('Y-m-d');
        $category = DB::table('categories')->insertGetId(['organization_id' => $org, 'name' => "Bench {$run}", 'status' => 'active']);
        $product = DB::table('products')->insertGetId(['organization_id' => $org, 'product_code' => "BE{$run}", 'category_id' => $category,
            'name' => "Bench beer {$run}", 'base_unit' => 'bottle', 'purchase_price' => 800, 'avg_cost' => 800, 'selling_price' => 1200,
            'quantity_in_stock' => 1000, 'min_stock' => 0, 'status' => 'active']);
        $unit = DB::table('product_units')->insertGetId(['product_id' => $product, 'unit_name' => 'bottle', 'conversion_factor' => 1,
            'selling_price' => 1200, 'is_base' => 1]);
        DB::statement("INSERT INTO sales (organization_id, receipt_no, sale_date, subtotal, discount, total_amount, amount_paid, credit_amount, status, sold_by)
            SELECT ?, CONCAT('E', ?, '-', seq), TIMESTAMP(DATE_SUB(?, INTERVAL (seq MOD 365) DAY), SEC_TO_TIME(28800 + (seq MOD 50000))),
                   3600, 0, 3600, 3600, 0, 'completed', ? FROM seq_1_to_".self::SALES, [$org, $run, $end, $owner->id]);
        DB::statement("INSERT INTO sale_items (sale_id, product_id, unit_id, quantity, base_quantity, unit_price, unit_cost, subtotal, cost_total, line_status)
            SELECT s.id, ?, ?, 1, 1, 1200, 800, 1200, 800, 'active' FROM sales s JOIN seq_1_to_3 WHERE s.organization_id = ?", [$product, $unit, $org]);
        DB::statement("INSERT INTO payments (sale_id, method, amount, reference, received_by, paid_at)
            SELECT s.id, 'cash', 3600, '', ?, s.sale_date FROM sales s WHERE s.organization_id = ?", [$owner->id, $org]);

        memory_reset_peak_usage();
        $base = memory_get_usage();
        $t = microtime(true);
        $export = OrganizationExport::build($org, 'bench');
        $seconds = microtime(true) - $t;
        $memory = (memory_get_peak_usage() - $base) / 1048576;
        $size = filesize($export['file']);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($export['file']));
        $this->assertSame(self::SALES * 3 + 1, substr_count((string) $zip->getFromName('sale_items.csv'), "\n"));
        $zip->close();
        @unlink($export['file']);

        $this->assertSame(self::SALES, $export['counts']['sales']);
        $this->assertSame(self::SALES, $export['counts']['payments']);
        fwrite(STDERR, sprintf("\nB11 export benchmark: %d rows in %d tables, %.2f s, %.1f MB file, %.1f MB peak PHP memory\n",
            $export['rows'], $export['tables'], $seconds, $size / 1048576, $memory));
        $this->assertLessThan(60.0, $seconds, 'export time');
        $this->assertLessThan(256.0, $memory, 'export memory');
    }
}
