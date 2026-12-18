<?php

namespace App\Actions\Tables;

use App\Models\OrderItem;
use App\Models\SaleItem;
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

    public const CLOSED = 'The tab of this order was closed, moved or merged before the order arrived. Check the table, then record the order again.';

    public const SENT = 'This round of table %s was already sent before the connection was lost. Check the bill, then record what is missing.';

    public const EARLIER = 'The earlier bill of table %s is still open, so this order was not added to it. Check that bill first.';

    public const BUSY = 'Table %s has a round still being taken. Finish it on the table\'s tab first.';

    public function __construct(
        private readonly OpenTab $open,
        private readonly AddDraftItem $add,
        private readonly ServeRound $serve,
        private readonly UpdateDraftItem $drafts,
    ) {}

    /**
     * F7b offline orders: no key of its own when the sync already claimed one in this transaction (P-047).
     * $tab: the open tab the order was taken for, so it never lands on the bill of later guests.
     * $notTab: a tab already paid on the device, so new guests never land on that earlier bill.
     * $replaces: the draft lines this device already counts in $lines (the round was being taken when the
     * connection went). Only those are replaced: a line of somebody else refuses the order (BUSY), and a
     * line served meanwhile refuses it too (SENT) unless the whole round was: never lost, never billed twice.
     *
     * @param  list<array{product_id: int, unit_id: int, quantity: int}>  $lines
     * @param  list<int>  $replaces
     * @return array{session_id: int, sale_id: int, served: int, opened: bool, table_code: string}
     */
    public function __invoke(int $tableId, array $lines, ?string $clientId, int $userId, int $waiterId, int $tab = 0, int $notTab = 0, array $replaces = []): array
    {
        $request = ['table_id' => $tableId, 'items' => $lines];
        try {
            return DB::transaction(function () use ($tableId, $lines, $clientId, $userId, $waiterId, $tab, $notTab, $replaces, $request): array {
                $key = $clientId === null ? null : TabKeys::claim($clientId, self::ACTION, $request, $userId);

                $table = Floor::table($tableId, lock: true);
                if ($table === null || ! $table->active) {
                    throw ValidationException::withMessages(['table_id' => 'Table not found or not active.']);
                }
                $sessionId = TableSession::query()->where('table_id', $tableId)->where('status', 'open')->lockForUpdate()->value('id');
                if ($tab > 0 && (int) $sessionId !== $tab) {
                    throw ValidationException::withMessages(['table_id' => self::CLOSED]);
                }
                if ($notTab > 0 && (int) $sessionId === $notTab) {
                    throw ValidationException::withMessages(['table_id' => sprintf(self::EARLIER, $table->code)]);
                }
                $opened = $sessionId === null;
                if ($opened) {
                    $sessionId = ($this->open)($tableId, $waiterId, $userId)->id;
                } else {
                    $round = fn (string $state) => OrderItem::query()->join('orders as o', 'o.id', '=', 'order_items.order_id')
                        ->where('o.table_session_id', $sessionId)->where('order_items.state', $state);
                    $served = $replaces === [] ? collect() : $round('served')->whereIn('order_items.id', $replaces)
                        ->get(['order_items.id', 'order_items.product_id', 'order_items.unit_id', 'order_items.quantity']);
                    if ($served->isNotEmpty()) {
                        if (self::sameRound($served->toArray(), $lines) && ! $round('draft')->whereIn('order_items.id', $replaces)->exists()) {
                            // Exactly this round was served online and only the answer was lost: nothing more to do.
                            return ['session_id' => (int) $sessionId, 'sale_id' => (int) SaleItem::query()->where('order_item_id', $served[0]->id)->value('sale_id'),
                                'served' => 0, 'opened' => false, 'table_code' => (string) $table->code];
                        }
                        throw ValidationException::withMessages(['table_id' => sprintf(self::SENT, $table->code)]);
                    }
                    if ($round('draft')->where('o.state', 'draft')->whereNotIn('order_items.id', $replaces)->exists()) {
                        throw ValidationException::withMessages(['table_id' => sprintf(self::BUSY, $table->code)]);
                    }
                    if ($replaces !== []) {
                        $this->drafts->clear((int) $sessionId);
                    }
                }

                foreach ($lines as $line) {
                    ($this->add)((int) $sessionId, $line['product_id'], $line['unit_id'], $line['quantity'], $userId);
                }
                $served = ($this->serve)((int) $sessionId, $userId);
                if ($key !== null) {
                    TabKeys::finish($key, 'Order sent to table '.$table->code, 'sale', (int) $served['sale']->id);
                }

                return ['session_id' => (int) $sessionId, 'sale_id' => (int) $served['sale']->id, 'served' => (int) $served['served'],
                    'opened' => $opened, 'table_code' => (string) $table->code];
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $clientId !== null && TabKeys::isDuplicate($e) ? TabKeys::duplicate($clientId, self::ACTION, $request) : $e;
        }
    }

    /**
     * The same products, units and quantities, in any order.
     *
     * @param  list<array<string, mixed>>  $a
     * @param  list<array<string, mixed>>  $b
     */
    private static function sameRound(array $a, array $b): bool
    {
        $sum = function (array $lines): array {
            $out = [];
            foreach ($lines as $line) {
                $key = $line['product_id'].'-'.$line['unit_id'];
                $out[$key] = ($out[$key] ?? 0) + (int) $line['quantity'];
            }
            ksort($out);

            return $out;
        };

        return $sum($a) === $sum($b);
    }

    /** The waiter of a tab this order opens: the waiter themself, else the table's only assigned waiter. */
    public static function waiterFor(int $tableId, int $userId): int
    {
        return WaiterTables::restricted() ? $userId : (int) WaiterTables::defaultWaiter($tableId);
    }
}
