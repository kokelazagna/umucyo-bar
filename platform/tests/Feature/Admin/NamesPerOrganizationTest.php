<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Feature\Sync\SyncFixtures;
use Tests\Feature\Tables\TablesFixtures;
use Tests\TestCase;

/**
 * D-126 (migration 004): two bars may use the same category, expense category, area, table code and barcode; one bar
 * may not use any of them twice; neither bar sees or changes the other's.
 */
class NamesPerOrganizationTest extends TestCase
{
    use DatabaseTransactions, SyncFixtures, TablesFixtures {
        SyncFixtures::snapshot insteadof TablesFixtures;
    }

    private const OLD = ['categories' => 'name', 'expense_categories' => 'name', 'bar_areas' => 'uq_area_name', 'products' => 'barcode', 'bar_tables' => 'uq_table_code'];

    private function expense(string $category): array
    {
        return ['category_id' => '__other__', 'category_other' => $category, 'description' => 'Power', 'amount' => '500',
            'payment_method' => 'mobile_money', 'expense_date' => now()->format('Y-m-d')];
    }

    /** Sets up one bar with fixed names. @return array<string, int> */
    private function bar(string $t): array
    {
        $area = (int) $this->api('areas', ['name' => 'Terrace '.$t, 'sort_order' => 1])->assertCreated()->json('data.id');
        $category = $this->newCategory('Beer '.$t);
        $this->nextRequest();
        $product = $this->newProduct($category, ['name' => 'Lager '.$t, 'barcode' => 'BC'.$t]);
        $this->api('expenses', $this->expense('Electricity '.$t))->assertCreated();

        return ['area' => $area, 'category' => $category, 'product' => (int) $product['id'], 'table' => $this->newTable($area, ['code' => 'T1'.$t])];
    }

    public function test_two_bars_use_the_same_names_and_never_reach_each_other(): void
    {
        $t = $this->token();
        [$managerB] = $this->actingMember('manager');
        $b = $this->bar($t);
        $rowsB = fn () => [DB::table('categories')->find($b['category']), DB::table('bar_areas')->find($b['area']), DB::table('bar_tables')->find($b['table']), DB::table('products')->find($b['product'])];
        $before = $rowsB();

        [$managerA] = $this->actingMember('manager');
        Cache::flush();
        $a = $this->bar($t);
        foreach ($a as $key => $id) {
            $this->assertNotSame($b[$key], $id, $key);
        }

        // Found by name, code or barcode: only the own record.
        $scan = $this->nextRequest()->spa()->getJson('/api/v1/pos/products?q=BC'.$t)->assertOk()->json('data');
        $this->assertSame([$a['product']], array_column($scan, 'id'));
        $list = $this->nextRequest()->spa()->getJson('/api/v1/products?q=BC'.$t)->assertOk()->json('data');
        $this->assertSame([$a['product']], array_column($list, 'id'));
        $floor = $this->nextRequest()->spa()->getJson('/api/v1/tables')->assertOk()->json('data');
        $this->assertSame([$a['table']], array_column($floor, 'id'));

        // An offline expense with a category name that both bars use lands in the own category.
        $result = $this->pushResult('expense_create', ['description' => 'Offline power', 'amount' => '700', 'payment_method' => 'mobile_money',
            'expense_date' => now()->format('Y-m-d'), 'new_category' => 'Electricity '.$t]);
        $this->assertSame('accepted', $result['status'], json_encode($result));
        $own = DB::table('expenses as e')->join('expense_categories as c', 'c.id', '=', 'e.expense_category_id')
            ->where('e.organization_id', $managerA->organization_id)->get(['c.organization_id', 'c.id']);
        $this->assertCount(2, $own);
        $this->assertSame([(int) $managerA->organization_id], array_values(array_unique($own->pluck('organization_id')->map(fn ($v) => (int) $v)->all())));
        $this->assertCount(1, $own->pluck('id')->unique());
        $this->assertSame(1, DB::table('expenses')->where('organization_id', $managerB->organization_id)->count());

        $this->nextRequest()->spa()->putJson('/api/v1/tables/'.$b['table'], ['code' => 'X', 'area_id' => $a['area'], 'capacity' => 2])->assertNotFound();
        $this->assertEquals($before, $rowsB());
    }

    public function test_one_bar_still_cannot_use_a_name_twice(): void
    {
        $t = $this->token();
        $this->actingMember('manager');
        $bar = $this->bar($t);
        Cache::flush();

        $this->api('categories', ['name' => 'Beer '.$t])->assertStatus(422)->assertJsonPath('errors.name.0', 'A category with this name already exists.');
        $this->assertSame(['That area name already exists.'], $this->errorsOf($this->api('areas', ['name' => 'Terrace '.$t])));
        $this->api('products', $this->productPayload($bar['category'], ['barcode' => 'BC'.$t]))->assertStatus(422)->assertSee('This barcode is already used by another product.');

        // The index is per area; the bar-wide rule is the app's: adding, renaming and moving.
        $lounge = $this->newArea();
        $taken = ['That table code already exists.'];
        $this->assertSame($taken, $this->errorsOf($this->api('tables', ['code' => 't1'.$t, 'area_id' => $lounge, 'capacity' => 4])));
        $other = $this->newTable($lounge, ['code' => 'L1'.$t]);
        $this->assertSame($taken, $this->errorsOf($this->nextRequest()->spa()->putJson('/api/v1/tables/'.$other, ['code' => 'T1'.$t, 'area_id' => $lounge, 'capacity' => 4, 'active' => true])));
        $this->assertSame($taken, $this->errorsOf($this->nextRequest()->spa()->putJson('/api/v1/tables/'.$other, ['code' => 'T1'.$t, 'area_id' => $bar['area'], 'capacity' => 4, 'active' => true])));
        $this->nextRequest()->spa()->putJson('/api/v1/tables/'.$bar['table'], ['code' => 'T1'.$t, 'area_id' => $lounge, 'capacity' => 8, 'active' => true])
            ->assertOk()->assertJsonPath('data.area_id', $lounge);
    }

    public function test_only_the_platform_wide_name_indexes_are_gone(): void
    {
        foreach (self::OLD as $table => $index) {
            $this->assertNotContains($index, array_column(Schema::getIndexes($table), 'name'), $table);
        }
        foreach (['products' => 'product_code', 'sales' => 'receipt_no', 'purchases' => 'reference_no', 'users' => 'email', 'sync_log' => 'uq_sync_client'] as $table => $index) {
            $this->assertContains($index, array_column(Schema::getIndexes($table), 'name'), $table);
        }
    }

    public function test_the_undo_refuses_while_two_bars_share_a_name(): void
    {
        $t = $this->token();
        foreach ([1, 2] as $_) {
            [$manager] = $this->actingMember('manager');
            DB::table('categories')->insert(['organization_id' => $manager->organization_id, 'name' => 'Shared '.$t]);
        }
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Nothing was changed');
        (require database_path('migrations/2026_12_15_000002_names_belong_to_each_organization.php'))->down();
    }
}
