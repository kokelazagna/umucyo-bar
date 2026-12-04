<?php

namespace Tests\Feature\Sales;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Money\MoneyFixtures;

/** B7 helpers: stocked products (bought through a confirmed B5 purchase) and checkouts. */
trait SalesFixtures
{
    use MoneyFixtures;

    /**
     * A product (bottle 1,200 RWF, crate of 24 at 27,000) with $bottles in stock at $cost per bottle.
     *
     * @return array{0: int, 1: array<string, int>}
     */
    protected function stockedProduct(int $bottles = 48, string $cost = '800'): array
    {
        [$product, $units] = $this->stockProduct();
        $this->confirm($this->newPurchase($this->newSupplier(), [[$product, $units['bottle'], $bottles, $cost]]));

        return [$product, $units];
    }

    /** Logs in a new member with $role in the organization of $colleague. */
    protected function colleague(string $role, User $colleague): User
    {
        [$user] = $this->member($role, Organization::query()->findOrFail($colleague->organization_id));
        $this->loginAs($user);

        return $user;
    }

    protected function key(): string
    {
        return 'k-'.bin2hex(random_bytes(8));
    }

    /**
     * @param  list<array{0: int, 1: int, 2: int|string}>  $lines  [product, unit, quantity]
     * @param  list<array{0: string, 1: string|int, 2?: string}>  $payments  [method, amount, reference]
     */
    protected function checkoutPayload(array $lines, array $payments = [], array $overrides = []): array
    {
        return array_merge([
            'client_id' => $this->key(),
            'items' => array_map(fn ($l) => ['product_id' => $l[0], 'unit_id' => $l[1], 'quantity' => (string) $l[2]], $lines),
            'payments' => array_map(fn ($p) => ['method' => $p[0], 'amount' => (string) $p[1], 'reference' => $p[2] ?? ''], $payments),
            'discount' => '0',
            'customer_id' => '0',
        ], $overrides);
    }

    protected function checkout(array $payload): TestResponse
    {
        return $this->nextRequest()->spa()->postJson('/api/v1/sales', $payload);
    }
}
