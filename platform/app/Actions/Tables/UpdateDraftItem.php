<?php

namespace App\Actions\Tables;

use App\Models\OrderItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * W13: change or remove a draft line (legacy update_draft_item, :161-186;
 * clear_draft_items, :189-202). Draft lines are not financial records: a
 * quantity of 0 deletes the line, like legacy. Served lines never change here.
 */
class UpdateDraftItem
{
    /** @return bool true when the line was removed */
    public function __invoke(int $sessionId, int $itemId, int $quantity): bool
    {
        return DB::transaction(function () use ($sessionId, $itemId, $quantity): bool {
            $row = OrderItem::query()->select('order_items.*', 'o.state as order_state', 'o.table_session_id')
                ->join('orders as o', 'o.id', '=', 'order_items.order_id')
                ->whereKey($itemId)->lockForUpdate()->first();
            if ($row === null || (int) $row->table_session_id !== $sessionId) {
                throw ValidationException::withMessages(['item' => 'Draft item not found for this table.']);
            }
            if ($row->getRawOriginal('state') !== 'draft' || $row->order_state !== 'draft') {
                throw ValidationException::withMessages(['item' => 'Only unserved draft items can be changed.']);
            }
            if ($quantity <= 0) {
                OrderItem::query()->whereKey($itemId)->first()?->delete();

                return true;
            }
            if ($quantity > 100000) {
                throw ValidationException::withMessages(['quantity' => 'Quantity must be a whole number from 1 to 100000.']);
            }
            OrderItem::query()->whereKey($itemId)->update(['quantity' => $quantity,
                'base_quantity' => $quantity * (int) $row->conversion_factor_snapshot]);

            return false;
        });
    }

    /** Legacy clear_draft_items: every draft line of the session's draft rounds. */
    public function clear(int $sessionId): int
    {
        return DB::transaction(function () use ($sessionId): int {
            $items = OrderItem::query()->select('order_items.id')
                ->join('orders as o', 'o.id', '=', 'order_items.order_id')
                ->where('o.table_session_id', $sessionId)->where('order_items.state', 'draft')->where('o.state', 'draft')
                ->lockForUpdate()->get();
            foreach ($items as $item) {
                OrderItem::query()->whereKey($item->id)->first()?->delete();
            }

            return $items->count();
        });
    }
}
