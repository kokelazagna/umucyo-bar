<?php

namespace App\Actions\Tables;

use App\Models\OrderItem;
use App\Models\TableSession;
use App\Support\Tables\Floor;
use App\Support\Tables\TabKeys;
use App\Support\Tables\WaiterTables;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * D-105 product-first order (WAITER_AREAS_PROPOSAL.md §4c): in ONE transaction, open the table's tab
 * if it has none, add the round's lines and serve them (stock out, onto the bill), with the same
 * actions and rules as the tab page (OpenTab, AddDraftItem, ServeRound). Any refusal rolls everything
 * back, so a dropped connection never leaves half an order. The required key (P-033) is the first
 * statement: a double tap or a retry answers 409 and adds nothing.
 *
 * A tab that already has a round being taken is refused: serving would also send those lines,
 * which someone else may still be taking.
 */
class PlaceTableOrder
{
    public const ACTION = 'table_order_online';

    public const BUSY = 'Table %s has a round still being taken. Finish it on the table\'s tab first.';

    public function __construct(
        private readonly OpenTab $open,
        private readonly AddDraftItem $add,
        private readonly ServeRound $serve,
    ) {}

    /**
     * @param  list<array{product_id: int, unit_id: int, quantity: int}>  $lines
     * @return array{session_id: int, sale_id: int, served: int, opened: bool, table_code: string}
     */
    public function __invoke(int $tableId, array $lines, string $clientId, int $userId, int $waiterId): array
    {
        $request = ['table_id' => $tableId, 'items' => $lines];
        try {
            return DB::transaction(function () use ($tableId, $lines, $clientId, $userId, $waiterId, $request): array {
                $key = TabKeys::claim($clientId, self::ACTION, $request, $userId);

                $table = Floor::table($tableId, lock: true);
                if ($table === null || ! $table->active) {
                    throw ValidationException::withMessages(['table_id' => 'Table not found or not active.']);
                }
                $sessionId = TableSession::query()->where('table_id', $tableId)->where('status', 'open')->lockForUpdate()->value('id');
                $opened = $sessionId === null;
                if ($opened) {
                    $sessionId = ($this->open)($tableId, $waiterId, $userId)->id;
                } else {
                    $busy = OrderItem::query()->join('orders as o', 'o.id', '=', 'order_items.order_id')
                        ->where('o.table_session_id', $sessionId)->where('o.state', 'draft')->where('order_items.state', 'draft')->exists();
                    if ($busy) {
                        throw ValidationException::withMessages(['table_id' => sprintf(self::BUSY, $table->code)]);
                    }
                }

                foreach ($lines as $line) {
                    ($this->add)((int) $sessionId, $line['product_id'], $line['unit_id'], $line['quantity'], $userId);
                }
                $served = ($this->serve)((int) $sessionId, $userId);
                TabKeys::finish($key, 'Order sent to table '.$table->code, 'sale', (int) $served['sale']->id);

                return ['session_id' => (int) $sessionId, 'sale_id' => (int) $served['sale']->id, 'served' => (int) $served['served'],
                    'opened' => $opened, 'table_code' => (string) $table->code];
            });
        } catch (UniqueConstraintViolationException $e) {
            throw TabKeys::isDuplicate($e) ? TabKeys::duplicate($clientId, self::ACTION, $request) : $e;
        }
    }

    /** The waiter of a tab this order opens: the waiter themself, else the table's only assigned waiter. */
    public static function waiterFor(int $tableId, int $userId): int
    {
        return WaiterTables::restricted() ? $userId : (int) WaiterTables::defaultWaiter($tableId);
    }
}
