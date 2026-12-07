<?php

namespace App\Actions\Tables;

use App\Models\BarTable;
use App\Models\Order;
use App\Models\Sale;
use App\Models\TableSession;
use App\Services\AuditLogger;
use App\Services\Money;
use App\Support\Tables\Floor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Close a tab opened by mistake (legacy close_empty_table_session, :73-99).
 * P-035 T5: a bill whose every line was voided and that received no payment
 * no longer blocks the table: it is cancelled "Closed with every line
 * voided" (never deleted). T6: the draft round is closed too.
 */
class CloseEmptyTab
{
    public const NOT_EMPTY = 'This table already has served items or a bill. Settle the bill (or void the items) instead of closing it.';

    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(int $sessionId, int $userId): void
    {
        DB::transaction(function () use ($sessionId, $userId): void {
            $session = Floor::lockOpenSession($sessionId);
            $served = Floor::servedLineCount($sessionId);
            $sale = Floor::lockOpenSale($sessionId);
            $emptySale = $sale !== null && Floor::activeLineCount($sale->id) === 0
                && Money::cmp(Floor::paymentsTotal($sale->id), '0') <= 0
                && Money::cmp((string) $sale->getRawOriginal('amount_paid'), '0') <= 0;
            if ($served > 0 || ($sale !== null && ! $emptySale)) {
                throw ValidationException::withMessages(['session' => self::NOT_EMPTY]);
            }
            $code = BarTable::query()->whereKey($session->table_id)->whereHas('area')->value('code') ?? '#'.$session->table_id;
            $note = $emptySale ? 'Closed with every line voided' : 'Closed with nothing served';
            if ($emptySale) {
                Sale::query()->whereKey($sale->id)->update(['status' => 'cancelled', 'cancelled_by' => $userId,
                    'cancelled_at' => DB::raw('NOW()'), 'cancel_reason' => $note]);
            }
            TableSession::query()->whereKey($sessionId)->update(['status' => 'closed', 'closed_at' => DB::raw('NOW()'), 'closed_by' => $userId, 'notes' => $note]);
            Order::query()->where('table_session_id', $sessionId)->where('state', 'draft')->update(['state' => 'closed']);
            Floor::setTableStatus((int) $session->table_id, 'available');
            $this->audit->record('table_session_close', $userId, 'table_session', $sessionId, 'Table '.$code.' closed empty.'
                .($emptySale ? ' Bill '.$sale->receipt_no.' cancelled (every line voided).' : ''));
        });
    }
}
