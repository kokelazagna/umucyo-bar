<?php

namespace Tests\Feature\Tables;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Sales\SalesFixtures;

/** B8 helpers: an area with tables, tabs with served rounds, settlements. */
trait TablesFixtures
{
    use SalesFixtures;

    protected function newArea(): int
    {
        return (int) $this->nextRequest()->spa()->postJson('/api/v1/areas', ['name' => 'Area '.$this->token(), 'sort_order' => 1])
            ->assertCreated()->json('data.id');
    }

    protected function newTable(int $area, array $overrides = []): int
    {
        return (int) $this->nextRequest()->spa()->postJson('/api/v1/tables', array_merge(['code' => 'T'.$this->token(), 'area_id' => $area,
            'capacity' => 4, 'floor_position' => ''], $overrides))->assertCreated()->json('data.id');
    }

    protected function api(string $uri, array $payload = []): TestResponse
    {
        return $this->nextRequest()->spa()->postJson('/api/v1/'.$uri, $payload);
    }

    protected function openTab(int $table, int $waiter = 0): int
    {
        return (int) $this->api('table-sessions', ['table_id' => $table, 'waiter_id' => $waiter])->assertCreated()->json('data.id');
    }

    protected function addItem(int $session, int $product, int $unit, int|string $quantity, array $extra = []): TestResponse
    {
        return $this->api("table-sessions/{$session}/items", ['product_id' => $product, 'unit_id' => $unit, 'quantity' => $quantity, ...$extra]);
    }

    /** Opens a tab on $table, serves $bottles bottles of $product; returns [session, sale]. */
    protected function servedTab(int $table, int $product, int $bottleUnit, int $bottles): array
    {
        $session = $this->openTab($table);
        $this->addItem($session, $product, $bottleUnit, $bottles)->assertCreated();
        $sale = (int) $this->api("table-sessions/{$session}/serve")->assertOk()->json('sale_id');

        return [$session, $sale];
    }

    /** @param list<array{0: string, 1: string|int, 2?: string}> $payments */
    protected function settle(int $session, array $payments, array $overrides = []): TestResponse
    {
        return $this->api("table-sessions/{$session}/settle", array_merge([
            'client_id' => $this->key(),
            'payments' => array_map(fn ($p) => ['method' => $p[0], 'amount' => (string) $p[1], 'reference' => $p[2] ?? ''], $payments),
            'customer_id' => '0',
        ], $overrides));
    }

    /** D-105: puts $waiter on an area or a single table of their organization (as the Floor setup page would). */
    protected function giveWaiter(User $waiter, ?int $area = null, ?int $table = null): void
    {
        DB::table('waiter_assignments')->insert(['organization_id' => (int) $waiter->organization_id, 'user_id' => (int) $waiter->id,
            'area_id' => $area, 'table_id' => $table, 'assigned_by' => (int) $waiter->id]);
    }

    protected function errorsOf(TestResponse $response): array
    {
        return array_values(array_merge(...array_values($response->assertStatus(422)->json('errors'))));
    }
}
