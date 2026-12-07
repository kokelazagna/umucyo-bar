<?php

namespace App\Actions\Tables;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Services\Money;
use App\Support\Tables\Floor;
use App\Support\Tables\TabKeys;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * W13: add a line to the draft round (legacy add_draft_item, :117-158).
 * Drafts NEVER touch stock. An optional idempotency key (P-033, offline
 * table_draft_add in B10) makes a retry answer 409 instead of adding twice.
 */
class AddDraftItem
{
    public const ACTION = 'table_draft_add_online';

    public function __invoke(int $sessionId, int $productId, int $unitId, int $quantity, int $userId, ?string $clientId = null): OrderItem
    {
        $request = ['session_id' => $sessionId, 'product_id' => $productId, 'unit_id' => $unitId, 'quantity' => $quantity];
        try {
            return DB::transaction(function () use ($sessionId, $productId, $unitId, $quantity, $userId, $clientId, $request): OrderItem {
                $key = $clientId !== null ? TabKeys::claim($clientId, self::ACTION, $request, $userId) : null;
                if ($quantity < 1 || $quantity > 100000) {
                    throw ValidationException::withMessages(['quantity' => 'Quantity must be a whole number from 1 to 100000.']);
                }
                Floor::lockOpenSession($sessionId);
                $product = Product::query()->whereKey($productId)->first();
                if ($product === null || $product->getRawOriginal('status') !== 'active') {
                    throw ValidationException::withMessages(['product_id' => 'This product is not available.']);
                }
                $unit = ProductUnit::query()->whereKey($unitId)->where('product_id', $productId)->first();
                if ($unit === null) {
                    throw ValidationException::withMessages(['unit_id' => 'Invalid unit for this product.']);
                }
                $price = (string) $unit->getRawOriginal('selling_price');
                if (Money::cmp($price, '0') <= 0) {
                    throw ValidationException::withMessages(['unit_id' => '"'.$product->name.'" has no selling price for '.$unit->unit_name.'.']);
                }

                // Legacy get_or_create_draft_order: the newest draft order of the session.
                $orderId = Order::query()->where('table_session_id', $sessionId)->where('state', 'draft')->orderByDesc('id')->value('id')
                    ?? Order::create(['table_session_id' => $sessionId, 'sales_channel' => 'TABLE', 'created_by' => $userId, 'state' => 'draft'])->id;
                $factor = (int) $unit->conversion_factor;
                $item = OrderItem::create([
                    'order_id' => $orderId,
                    'product_id' => $productId,
                    'unit_id' => $unitId,
                    'conversion_factor_snapshot' => $factor,
                    'unit_price_snapshot' => $price,
                    'unit_cost_snapshot' => (string) $product->getRawOriginal('avg_cost'),
                    'quantity' => $quantity,
                    'base_quantity' => $quantity * $factor,
                    'state' => 'draft',
                ]);
                if ($key !== null) {
                    TabKeys::finish($key, 'Draft item added to the table tab.', 'order_item', $item->id);
                }

                return $item;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $clientId !== null && TabKeys::isDuplicate($e) ? TabKeys::duplicate($clientId, self::ACTION, $request) : $e;
        }
    }
}
