<?php

namespace Tests\Feature\Models;

use App\Models\Category;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

/** Minimal fixtures; every test using them runs inside DatabaseTransactions. */
trait TenantFixtures
{
    protected function tenant(): TenantContext
    {
        return TenantContext::current();
    }

    /** @return array{0: Organization, 1: User} */
    protected function organizationWithUser(): array
    {
        $user = User::factory()->create();

        return [Organization::findOrFail($user->organization_id), $user];
    }

    protected function productFor(Organization $organization, string $code): Product
    {
        return $this->tenant()->runFor($organization->id, function () use ($code) {
            $category = Category::create(['name' => 'Cat '.$code, 'status' => 'active']);

            return Product::create([
                'product_code' => $code, 'category_id' => $category->id, 'name' => 'Product '.$code,
                'base_unit' => 'bottle', 'purchase_price' => '1000.00', 'avg_cost' => '1000.0000',
                'selling_price' => '1500.00', 'quantity_in_stock' => 10, 'min_stock' => 2, 'status' => 'active',
            ]);
        });
    }
}
