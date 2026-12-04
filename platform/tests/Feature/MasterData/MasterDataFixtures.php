<?php

namespace Tests\Feature\MasterData;

use App\Models\Organization;
use App\Models\User;
use Tests\Feature\Auth\AuthFixtures;

/** B4 helpers on top of the B3 fixtures; tests run inside DatabaseTransactions. */
trait MasterDataFixtures
{
    use AuthFixtures;

    /** Logs in (real B3 session) as a new member with $role; returns [user, organization]. */
    protected function actingMember(string $role = 'manager', ?Organization $organization = null): array
    {
        [$user, , $organization] = $this->member($role, $organization);
        $this->nextRequest()->login($user->username)->assertOk();
        $this->nextRequest();

        return [$user, $organization];
    }

    protected function loginAs(User $user): void
    {
        $this->nextRequest()->login($user->username)->assertOk();
        $this->nextRequest();
    }

    protected function token(): string
    {
        return substr(bin2hex(random_bytes(4)), 0, 8);
    }

    protected function newCategory(string $name = ''): int
    {
        return (int) $this->spa()->postJson('/api/v1/categories', ['name' => $name ?: 'Cat '.$this->token()])
            ->assertCreated()->json('data.id');
    }

    /** @return array<string, mixed> a valid product payload */
    protected function productPayload(int $categoryId, array $overrides = []): array
    {
        return array_merge([
            'name' => 'Prod '.$this->token(),
            'category_id' => $categoryId,
            'brand' => 'Brand',
            'barcode' => null,
            'base_unit' => 'bottle',
            'purchase_price' => '800',
            'selling_price' => '1200',
            'min_stock' => '10',
            'expiry_date' => null,
            'status' => 'active',
            'units' => [['name' => 'crate', 'factor' => '24', 'price' => '27000']],
        ], $overrides);
    }

    protected function newProduct(int $categoryId, array $overrides = []): array
    {
        return $this->spa()->postJson('/api/v1/products', $this->productPayload($categoryId, $overrides))
            ->assertCreated()->json('data');
    }

    /** @return array<string, int> unit name => id */
    protected function unitIds(array $product): array
    {
        return collect($product['units'])->mapWithKeys(fn ($u) => [$u['unit_name'] => $u['id']])->all();
    }
}
