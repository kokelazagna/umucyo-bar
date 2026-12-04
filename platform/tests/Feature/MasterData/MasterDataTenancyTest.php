<?php

namespace Tests\Feature\MasterData;

use App\Models\Membership;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Cross-tenant tests for every B4 endpoint (CLAUDE.md §7): organization A's
 * session never reads, changes or links to organization B's records, and
 * request input cannot choose the organization.
 */
class MasterDataTenancyTest extends TestCase
{
    use DatabaseTransactions, MasterDataFixtures;

    /** Organization B's records, created through B's own session. */
    private function organizationB(): array
    {
        [$userB, $orgB] = $this->actingMember('owner');
        $category = $this->newCategory();
        $product = $this->newProduct($category);
        $supplier = $this->spa()->postJson('/api/v1/suppliers', ['name' => 'Sup B '.$this->token()])->assertCreated()->json('data.id');
        $customer = $this->nextRequest()->spa()->postJson('/api/v1/customers', ['full_name' => 'Cus B '.$this->token()])->assertCreated()->json('data.id');
        $this->nextRequest()->spa()->putJson('/api/v1/product-units/'.$this->unitIds($product)['crate'].'/conversion', ['factor' => 20, 'price' => '20000', 'reason' => 'B'])->assertOk();
        $this->nextRequest()->spa()->postJson('/api/v1/auth/logout')->assertNoContent();

        return compact('orgB', 'category', 'product', 'supplier', 'customer');
    }

    public function test_organization_a_cannot_read_change_or_toggle_organization_b_records(): void
    {
        $b = $this->organizationB();
        [, $orgA] = $this->actingMember('owner');
        $productB = $b['product']['id'];
        $crateB = $this->unitIds($b['product'])['crate'];

        $this->spa()->getJson("/api/v1/categories/{$b['category']}")->assertNotFound();
        $this->spa()->putJson("/api/v1/categories/{$b['category']}", ['name' => 'Hijack'])->assertNotFound();
        $this->spa()->postJson("/api/v1/categories/{$b['category']}/toggle")->assertNotFound();
        $this->spa()->getJson("/api/v1/products/{$productB}")->assertNotFound();
        $this->spa()->putJson("/api/v1/products/{$productB}", $this->productPayload($b['category']))->assertNotFound();
        // not found comes before validation: an invalid body still answers 404, never a B-dependent 422
        foreach (['categories' => $b['category'], 'products' => $productB, 'suppliers' => $b['supplier'], 'customers' => $b['customer']] as $list => $id) {
            $this->spa()->putJson("/api/v1/{$list}/{$id}", [])->assertNotFound();
        }
        $this->spa()->postJson("/api/v1/products/{$productB}/toggle")->assertNotFound();
        $this->spa()->getJson("/api/v1/suppliers/{$b['supplier']}")->assertNotFound();
        $this->spa()->getJson("/api/v1/suppliers/{$b['supplier']}/history")->assertNotFound();
        $this->spa()->putJson("/api/v1/suppliers/{$b['supplier']}", ['name' => 'Hijack'])->assertNotFound();
        $this->spa()->postJson("/api/v1/suppliers/{$b['supplier']}/toggle")->assertNotFound();
        $this->spa()->getJson("/api/v1/customers/{$b['customer']}")->assertNotFound();
        $this->spa()->putJson("/api/v1/customers/{$b['customer']}", ['full_name' => 'Hijack'])->assertNotFound();
        $this->spa()->postJson("/api/v1/customers/{$b['customer']}/toggle")->assertNotFound();
        $this->spa()->putJson("/api/v1/product-units/{$crateB}/conversion", ['factor' => 2, 'price' => '1'])->assertNotFound();

        // Lists and the price history show nothing of B.
        foreach (['categories', 'products', 'suppliers', 'customers', 'product-units/history'] as $list) {
            $this->assertSame([], $this->spa()->getJson("/api/v1/{$list}")->assertOk()->json('data'), $list);
        }

        // B is unchanged.
        $this->assertSame(20, (int) DB::table('product_units')->where('id', $crateB)->value('conversion_factor'));
        $this->assertSame(0, DB::table('audit_logs')->where('organization_id', $orgA->id)->whereNotIn('action', ['login'])->count());
    }

    public function test_organization_a_cannot_link_its_records_to_organization_b(): void
    {
        $b = $this->organizationB();
        $this->actingMember('owner');
        $categoryA = $this->newCategory();
        $productA = $this->newProduct($categoryA);

        // B's category is "not found" for A's products.
        $this->spa()->postJson('/api/v1/products', $this->productPayload($b['category']))
            ->assertUnprocessable()->assertJsonPath('errors.category_id.0', 'Choose a category.');
        $this->spa()->putJson("/api/v1/products/{$productA['id']}", $this->productPayload($b['category'], ['name' => $productA['name']]))
            ->assertUnprocessable()->assertJsonPath('errors.category_id.0', 'Choose a category.');

        // B's unit id cannot be updated or removed through A's product.
        $crateB = $this->unitIds($b['product'])['crate'];
        foreach ([['id' => $crateB, 'name' => 'crate', 'factor' => '2', 'price' => '1'], ['id' => $crateB, 'remove' => true, 'name' => 'crate', 'factor' => '', 'price' => '']] as $row) {
            $this->spa()->putJson("/api/v1/products/{$productA['id']}", $this->productPayload($categoryA, ['name' => $productA['name'], 'units' => [$row]]))
                ->assertUnprocessable()->assertJsonPath('errors.units.0', 'That selling unit was not found.');
        }
        $this->assertTrue(DB::table('product_units')->where('id', $crateB)->where('conversion_factor', 20)->exists());
    }

    public function test_the_organization_comes_from_the_session_not_from_the_request(): void
    {
        $b = $this->organizationB();
        [, $orgA] = $this->actingMember('manager');

        $category = $this->spa()->postJson('/api/v1/categories?organization_id='.$b['orgB']->id, [
            'name' => 'Mine '.$this->token(), 'organization_id' => $b['orgB']->id,
        ])->assertCreated()->json('data.id');
        $customer = $this->spa()->withHeader('X-Organization-Id', (string) $b['orgB']->id)
            ->postJson('/api/v1/customers', ['full_name' => 'Mine', 'organization_id' => $b['orgB']->id])->assertCreated()->json('data.id');

        $this->assertSame($orgA->id, (int) DB::table('categories')->where('id', $category)->value('organization_id'));
        $this->assertSame($orgA->id, (int) DB::table('customers')->where('id', $customer)->value('organization_id'));
        $this->assertSame(1, $this->spa()->getJson('/api/v1/categories?organization_id='.$b['orgB']->id)->json('meta.total'));
    }

    public function test_switching_organization_switches_the_master_data(): void
    {
        [$user, $orgA] = $this->actingMember('owner');
        $this->newCategory('Only A '.$this->token());
        $orgB = $this->organization();
        $membershipB = $this->membership($user, $orgB, 'stock_manager');

        $this->nextRequest()->spa()->postJson('/api/v1/auth/organization', ['membership_id' => $membershipB->id])->assertOk();
        $this->nextRequest()->spa()->getJson('/api/v1/categories')->assertOk()->assertJsonCount(0, 'data');
        // stock_manager in B: catalog yes, customers no
        $this->nextRequest()->spa()->getJson('/api/v1/customers')->assertForbidden();
        $this->assertInstanceOf(Membership::class, $membershipB);
    }
}
