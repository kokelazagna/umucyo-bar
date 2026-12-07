<?php

namespace App\Actions\Tables;

use App\Models\TableSession;
use App\Services\AuditLogger;
use App\Support\Tables\Floor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * W17: move an open tab to another table (manager; legacy
 * transfer_table_session, :575-617). Orders, bill and payments keep pointing
 * at the same session, so nothing moves but the session's table.
 * U2: both table rows are locked in ascending id order before the session
 * (legacy locked neither table).
 */
class TransferTab
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(int $sessionId, int $targetTableId, string $reason, int $userId): TableSession
    {
        if (mb_strlen($reason) < 3) {
            throw ValidationException::withMessages(['reason' => 'A reason of at least 3 characters is required to transfer a table.']);
        }

        return DB::transaction(function () use ($sessionId, $targetTableId, $reason, $userId): TableSession {
            $sourceId = (int) TableSession::query()->whereKey($sessionId)->value('table_id');
            $ids = array_values(array_unique(array_filter([$sourceId, $targetTableId], fn (int $id) => $id > 0)));
            sort($ids);
            foreach ($ids as $id) {
                Floor::table($id, lock: true);
            }
            $session = Floor::lockOpenSession($sessionId);
            if ((int) $session->table_id !== $sourceId) {
                throw ValidationException::withMessages(['session' => Floor::NOT_OPEN]); // moved meanwhile: reload
            }
            $source = Floor::table($sourceId);
            $target = Floor::table($targetTableId);
            if ($target === null || ! $target->active) {
                throw ValidationException::withMessages(['target_table_id' => 'Target table not found or not active.']);
            }
            if ($target->id === $source?->id) {
                throw ValidationException::withMessages(['target_table_id' => 'Choose a different table.']);
            }
            if ($target->getRawOriginal('status') === 'out_of_service') {
                throw ValidationException::withMessages(['target_table_id' => 'Table '.$target->code.' is out of service.']);
            }
            if (TableSession::query()->where('table_id', $target->id)->where('status', 'open')->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['target_table_id' => 'Table '.$target->code.' already has an open session.']);
            }

            TableSession::query()->whereKey($sessionId)->update(['table_id' => $target->id]);
            Floor::setTableStatus($sourceId, 'available');
            Floor::setTableStatus($target->id, 'occupied');
            $this->audit->record('table_transfer', $userId, 'table_session', $sessionId,
                'Session moved from '.($source->code ?? '').' to '.$target->code.': '.$reason);

            return $session->refresh();
        });
    }
}
