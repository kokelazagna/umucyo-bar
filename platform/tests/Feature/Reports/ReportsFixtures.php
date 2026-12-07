<?php

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Tables\TablesFixtures;

/** B9 helpers: one business day written through the B4–B8 API, and report calls. */
trait ReportsFixtures
{
    use TablesFixtures;

    /**
     * Today, for the logged-in manager: till opened with 10,000; a product (cost 800, price 1,200) with 48 bottles;
     * a POS cash sale of 2 bottles; a tab of 2 + 1 bottles with the 1-bottle line voided, settled 2,400 cash;
     * 1 bottle written off as damaged; a 3,000 cash expense.
     *
     * @return array{session: int, product: int, units: array<string, int>, void_line: int, tab_sale: int}
     */
    protected function businessDay(): array
    {
        $session = $this->openSession('10000');
        [$product, $units] = $this->stockedProduct(48, '800');
        $this->checkout($this->checkoutPayload([[$product, $units['bottle'], 2]], [['cash', '2400']]))->assertCreated();

        $table = $this->newTable($this->newArea());
        [$tab, $sale] = $this->servedTab($table, $product, $units['bottle'], 2);
        $this->addItem($tab, $product, $units['bottle'], 1)->assertCreated();
        $this->api("table-sessions/{$tab}/serve")->assertOk();
        $line = (int) DB::table('sale_items')->where('sale_id', $sale)->orderByDesc('id')->value('id');
        $this->api("table-sessions/{$tab}/void", ['sale_item_id' => $line, 'reason' => 'Spilled'])->assertOk();
        $this->settle($tab, [['cash', '2400']])->assertOk();

        $this->nextRequest()->spa()->postJson('/api/v1/stock/adjustments', ['product_id' => $product, 'unit_id' => $units['bottle'],
            'quantity' => '1', 'type' => 'damaged', 'reason' => 'Broken'])->assertCreated();
        $this->nextRequest()->spa()->postJson('/api/v1/expenses', ['category_id' => '__other__', 'category_other' => 'Rent '.$this->token(),
            'description' => 'Rent', 'amount' => '3000', 'payment_method' => 'cash', 'expense_date' => now()->format('Y-m-d')])->assertCreated();

        return ['session' => $session, 'product' => $product, 'units' => $units, 'void_line' => $line, 'tab_sale' => $sale];
    }

    protected function report(string $slug, array $query = []): TestResponse
    {
        return $this->nextRequest()->spa()->getJson('/api/v1/reports/'.$slug.($query ? '?'.http_build_query($query) : ''));
    }

    protected function export(string $slug, array $query = []): TestResponse
    {
        return $this->nextRequest()->spa()->get('/api/v1/reports/'.$slug.'/export?'.http_build_query($query), ['Accept' => 'application/json']);
    }

    /** @return array<string, mixed> summary label => value */
    protected function summaryOf(TestResponse $response): array
    {
        return array_column($response->json('summary'), 1, 0);
    }
}
