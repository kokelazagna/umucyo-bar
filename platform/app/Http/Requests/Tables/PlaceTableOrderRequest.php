<?php

namespace App\Http\Requests\Tables;

use App\Support\Tables\TabKeys;

/**
 * D-105 POST tables/orders: a table, the lines of one round and a required idempotency key (P-033).
 * Lines: a list of {product_id, unit_id, quantity}, 1 to 50 of them; products, units, prices and stock
 * are checked by the same actions as a round added on the tab page.
 */
class PlaceTableOrderRequest extends TabRequest
{
    public const MAX_LINES = 50;

    protected function checks(): array
    {
        $lines = $this->input('items');

        return [
            'client_id' => preg_match(TabKeys::FORMAT, $this->text('client_id')) === 1 ? null : TabKeys::INVALID,
            'table_id' => $this->postInt('table_id') > 0 ? null : 'Choose a table.',
            'items' => is_array($lines) && $lines !== [] && count($lines) <= self::MAX_LINES && array_is_list($lines)
                ? null : 'Add 1 to '.self::MAX_LINES.' products to the order.',
        ];
    }

    /** @return list<array{product_id: int, unit_id: int, quantity: int}> */
    public function lines(): array
    {
        $int = fn ($v): int => is_scalar($v) ? (int) $v : 0;

        return array_map(fn ($line): array => [
            'product_id' => $int(is_array($line) ? ($line['product_id'] ?? 0) : 0),
            'unit_id' => $int(is_array($line) ? ($line['unit_id'] ?? 0) : 0),
            'quantity' => $int(is_array($line) ? ($line['quantity'] ?? 0) : 0),
        ], array_values((array) $this->input('items')));
    }

    public function clientId(): string
    {
        return $this->text('client_id');
    }
}
