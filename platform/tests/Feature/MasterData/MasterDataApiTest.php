<?php

namespace Tests\Feature\MasterData;

use App\Exceptions\ImmutableRecordException;
use App\Models\Product;
use App\Models\ProductPriceHistory;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** B4 behaviour that the parity scenario does not cover. */
class MasterDataApiTest extends TestCase
{
    use DatabaseTransactions, MasterDataFixtures;

    private function maxCode(string $table, string $column, string $prefix): int
    {
        return (int) DB::table($table)->where($column, 'like', $prefix.'%')
            ->selectRaw("COALESCE(MAX(CAST(SUBSTRING({$column}, 5) AS UNSIGNED)), 0) AS n")->value('n');
    }

    public function test_codes_continue_the_global_legacy_sequence_across_organizations(): void
    {
        $this->actingMember('owner');
        $category = $this->newCategory();
        $before = ['PRD' => $this->maxCode('products', 'product_code', 'PRD-'), 'SUP' => $this->maxCode('suppliers', 'supplier_code', 'SUP-'), 'CUS' => $this->maxCode('customers', 'customer_code', 'CUS-')];

        $product = $this->newProduct($category);
        $supplier = $this->spa()->postJson('/api/v1/suppliers', ['name' => 'S'])->assertCreated()->json('data.supplier_code');
        $customer = $this->spa()->postJson('/api/v1/customers', ['full_name' => 'C'])->assertCreated()->json('data.customer_code');

        $this->assertSame('PRD-'.str_pad((string) ($before['PRD'] + 1), 4, '0', STR_PAD_LEFT), $product['product_code']);
        $this->assertSame('SUP-'.str_pad((string) ($before['SUP'] + 1), 4, '0', STR_PAD_LEFT), $supplier);
        $this->assertSame('CUS-'.str_pad((string) ($before['CUS'] + 1), 4, '0', STR_PAD_LEFT), $customer);

        // another organization continues the same sequence (global UNIQUE keys until migration 004)
        $this->actingMember('owner');
        $other = $this->newProduct($this->newCategory());
        $this->assertSame('PRD-'.str_pad((string) ($before['PRD'] + 2), 4, '0', STR_PAD_LEFT), $other['product_code']);
    }

    public function test_a_product_is_created_with_its_base_and_extra_units_in_one_go(): void
    {
        $this->actingMember('stock_manager');
        $product = $this->newProduct($this->newCategory(), ['units' => [['name' => 'crate', 'factor' => '24', 'price' => ''], ['name' => 'PACK', 'factor' => 6, 'price' => 6500]]]);

        $units = collect($product['units'])->map(fn ($u) => [$u['unit_name'], $u['conversion_factor'], $u['selling_price'], $u['is_base']])->all();
        $this->assertSame([['bottle', 1, '1200.00', true], ['pack', 6, '6500.00', false], ['crate', 24, '28800.00', false]], $units);
        $this->assertSame('800.00', $product['purchase_price']);
        $this->assertSame(0, $product['quantity_in_stock']);
        $this->assertSame('0.0000', $product['avg_cost']);
    }

    public function test_a_failed_product_update_changes_nothing(): void
    {
        $this->actingMember('manager');
        $category = $this->newCategory();
        $product = $this->newProduct($category, ['units' => [['name' => 'can', 'factor' => '12', 'price' => '']]]);
        $before = DB::table('products')->where('id', $product['id'])->first();
        $unitsBefore = DB::table('product_units')->where('product_id', $product['id'])->orderBy('id')->get();

        // the base unit becomes 'can' while the unlisted extra unit 'can' still exists → uq_product_unit
        $this->spa()->putJson("/api/v1/products/{$product['id']}", $this->productPayload($category, [
            'name' => 'Renamed', 'base_unit' => 'can', 'selling_price' => '999', 'units' => [],
        ]))->assertUnprocessable()->assertJsonPath('errors.units.0', 'Each selling unit can be listed only once per product.');

        $this->assertEquals($before, DB::table('products')->where('id', $product['id'])->first());
        $this->assertEquals($unitsBefore, DB::table('product_units')->where('product_id', $product['id'])->orderBy('id')->get());
        $this->assertSame(0, DB::table('audit_logs')->where('entity_type', 'product')->where('entity_id', $product['id'])->where('action', 'product_update')->count());
    }

    public function test_a_product_update_never_touches_stock_or_cost_and_logs_price_changes(): void
    {
        $this->actingMember('manager');
        $category = $this->newCategory();
        $product = $this->newProduct($category);
        TenantContext::current()->runFor((int) DB::table('products')->where('id', $product['id'])->value('organization_id'),
            fn () => Product::query()->whereKey($product['id'])->update(['quantity_in_stock' => 40, 'avg_cost' => '777.1234']));

        $this->spa()->putJson("/api/v1/products/{$product['id']}", $this->productPayload($category, [
            'name' => $product['name'], 'selling_price' => '1250.5', 'quantity_in_stock' => 1, 'avg_cost' => '1', 'product_code' => 'X', 'units' => [],
        ]))->assertOk()->assertJsonPath('data.quantity_in_stock', 40)->assertJsonPath('data.avg_cost', '777.1234')
            ->assertJsonPath('data.product_code', $product['product_code'])->assertJsonPath('data.selling_price', '1250.50');

        $base = DB::table('product_units')->where('product_id', $product['id'])->where('is_base', 1)->first();
        $this->assertSame('1250.50', (string) $base->selling_price);
        $this->assertSame($product['name'].': selling price 1200.00 -> 1250.50',
            DB::table('audit_logs')->where('entity_id', $product['id'])->where('action', 'price_change')->value('details'));
    }

    public function test_unit_conversion_records_history_and_shows_it_newest_first(): void
    {
        [$manager] = $this->actingMember('manager');
        $product = $this->newProduct($this->newCategory());
        $crate = $this->unitIds($product)['crate'];

        $this->spa()->putJson("/api/v1/product-units/{$crate}/conversion", ['factor' => 20, 'price' => '24000', 'reason' => str_repeat('r', 300)])
            ->assertOk()->assertJsonPath('data.conversion_factor', 20)->assertJsonPath('data.selling_price', '24000.00');
        $this->spa()->putJson("/api/v1/product-units/{$this->unitIds($product)['bottle']}/conversion", ['factor' => 1, 'price' => '1300'])->assertOk();

        $this->assertSame('1300.00', (string) DB::table('products')->where('id', $product['id'])->value('selling_price'));
        $history = $this->spa()->getJson('/api/v1/product-units/history')->assertOk()->json('data');
        $this->assertCount(2, $history);
        $this->assertSame(['bottle', 1, '1300.00', 1, '1200.00', null], [$history[0]['unit_name'], $history[0]['conversion_factor'], $history[0]['selling_price'], $history[0]['previous_factor'], $history[0]['previous_price'], $history[0]['reason']]);
        $this->assertSame(['crate', 20, 24, '27000.00', 255, $manager->full_name, $product['name']],
            [$history[1]['unit_name'], $history[1]['conversion_factor'], $history[1]['previous_factor'], $history[1]['previous_price'], mb_strlen($history[1]['reason']), $history[1]['changed_by_name'], $history[1]['product_name']]);

        // price history is append-only
        $this->expectException(ImmutableRecordException::class);
        ProductPriceHistory::query()->where('product_id', $product['id'])->delete();
    }

    public function test_unit_conversion_validation(): void
    {
        $this->actingMember('owner');
        $crate = $this->unitIds($this->newProduct($this->newCategory()))['crate'];

        $this->spa()->putJson("/api/v1/product-units/{$crate}/conversion", ['factor' => 'x', 'price' => '1'])
            ->assertUnprocessable()->assertJsonPath('errors.factor.0', 'The conversion factor must be a whole number from 1 to 1000.');
        $this->spa()->putJson("/api/v1/product-units/{$crate}/conversion", ['factor' => 1001, 'price' => '1'])->assertUnprocessable();
        $this->spa()->putJson("/api/v1/product-units/{$crate}/conversion", ['factor' => 2, 'price' => 'abc'])
            ->assertUnprocessable()->assertJsonPath('errors.price.0', 'Enter a valid price.');
        $this->spa()->putJson('/api/v1/product-units/999999999/conversion', ['factor' => 2, 'price' => '1'])->assertNotFound();
        $this->assertSame(0, DB::table('product_price_history')->where('unit_id', $crate)->count());
    }

    public function test_lists_filter_and_page_like_legacy(): void
    {
        $this->actingMember('owner');
        $category = $this->newCategory();
        $other = $this->newCategory();
        $low = $this->newProduct($category, ['name' => 'Low Lager', 'min_stock' => '5', 'brand' => 'Skol']);
        $wine = $this->newProduct($other, ['name' => 'Wine', 'min_stock' => '0', 'status' => 'inactive']);

        // stock 0 <= minimum 0 is low too (legacy quantity_in_stock <= min_stock); newest first
        $this->assertSame([$wine['id'], $low['id']], array_column($this->spa()->getJson('/api/v1/products?low=1')->json('data'), 'id'));
        $this->assertSame([$low['id']], array_column($this->spa()->getJson('/api/v1/products?q=skol')->json('data'), 'id'));
        $this->assertSame([$low['id']], array_column($this->spa()->getJson("/api/v1/products?category={$category}")->json('data'), 'id'));
        $this->assertSame(['Wine'], array_column($this->spa()->getJson('/api/v1/products?status=inactive')->json('data'), 'name'));
        $this->spa()->getJson('/api/v1/products?per_page=1')->assertJsonPath('meta.per_page', 1)->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.name', 'Wine')->assertJsonPath('data.0.category_name', DB::table('categories')->where('id', $other)->value('name'));

        $this->spa()->getJson('/api/v1/categories')->assertJsonPath('meta.per_page', 12)->assertJsonPath('data.0.product_count', 1);

        $this->spa()->postJson('/api/v1/customers', ['full_name' => 'Zed', 'phone' => '0788 111 222'])->assertCreated();
        $this->spa()->postJson('/api/v1/customers', ['full_name' => 'Amy', 'status' => 'blocked'])->assertCreated();
        $this->assertSame(['Zed'], array_column($this->spa()->getJson('/api/v1/customers?q=111')->json('data'), 'full_name'));
        $this->assertSame(['Amy'], array_column($this->spa()->getJson('/api/v1/customers?status=blocked')->json('data'), 'full_name'));
        $this->assertSame([], $this->spa()->getJson('/api/v1/customers?debt=1')->json('data'));
    }

    public function test_supplier_list_and_history_totals_start_at_zero(): void
    {
        $this->actingMember('stock_manager');
        $id = $this->spa()->postJson('/api/v1/suppliers', ['name' => 'Inyange', 'email' => 'sales@inyange.test'])->assertCreated()->json('data.id');

        $this->spa()->getJson('/api/v1/suppliers')->assertOk()
            ->assertJsonPath('data.0.purchase_count', 0)->assertJsonPath('data.0.total_purchased', '0.00')->assertJsonPath('data.0.outstanding', '0.00');
        $this->spa()->getJson("/api/v1/suppliers/{$id}/history")->assertOk()
            ->assertJsonPath('summary', ['purchase_count' => 0, 'total_purchased' => '0.00', 'total_paid' => '0.00', 'outstanding' => '0.00'])
            ->assertJsonPath('purchases', []);
    }

    public function test_deliberate_differences_from_legacy(): void
    {
        $this->actingMember('manager');
        $category = $this->newCategory();

        // an unknown status is stored as 'active' (legacy stored an empty enum value)
        $this->spa()->postJson('/api/v1/products', $this->productPayload($category, ['status' => 'bogus']))
            ->assertCreated()->assertJsonPath('data.status', 'active');
        $this->spa()->postJson('/api/v1/suppliers', ['name' => 'Odd', 'status' => 'bogus'])->assertCreated()->assertJsonPath('data.status', 'active');

        // a category name taken in ANOTHER organization is free here (D-126); taken in this one it is a clean 422
        $name = 'Shared '.$this->token();
        $this->newCategory($name);
        $this->actingMember('manager');
        $this->spa()->postJson('/api/v1/categories', ['name' => $name])->assertCreated();
        $this->spa()->postJson('/api/v1/categories', ['name' => $name])
            ->assertUnprocessable()->assertJsonPath('errors.name.0', 'A category with this name already exists.');
    }
}
