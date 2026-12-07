<?php

namespace App\Actions\Tables;

use App\Models\TableSession;
use App\Services\AuditLogger;
use App\Support\Tables\Floor;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * W12: open a table (legacy table_service.php open_table_session, :30-69).
 * One open session per table: the table row is locked first (U2; legacy only
 * locked table_sessions, finding T13), then the open-session check runs.
 */
class OpenTab
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(int $tableId, int $waiterId, int $userId): TableSession
    {
        return DB::transaction(function () use ($tableId, $waiterId, $userId): TableSession {
            $table = Floor::table($tableId, lock: true);
            if ($table === null || ! $table->active) {
                throw ValidationException::withMessages(['table_id' => 'Table not found or not active.']);
            }
            if ($table->getRawOriginal('status') === 'out_of_service') {
                throw ValidationException::withMessages(['table_id' => 'Table '.$table->code.' is out of service.']);
            }
            $open = TableSession::query()->where('table_id', $table->id)->where('status', 'open')->lockForUpdate()->value('id');
            if ($open !== null) {
                throw ValidationException::withMessages(['table_id' => 'Table '.$table->code.' already has an open session (session #'.$open.').']);
            }
            if ($waiterId > 0 && ! self::activeStaff($waiterId)) {
                throw ValidationException::withMessages(['waiter_id' => 'Choose an active waiter.']);
            }

            $session = TableSession::create([
                'table_id' => $table->id,
                'opened_by' => $userId,
                'assigned_waiter_id' => $waiterId > 0 ? $waiterId : null,
                'status' => 'open',
            ]);
            Floor::setTableStatus($table->id, 'occupied');
            $this->audit->record('table_session_open', $userId, 'table_session', $session->id,
                'Table '.$table->code.' opened'.($waiterId > 0 ? ' (waiter assigned)' : ''));

            return $session;
        });
    }

    /** Legacy find_waiter / get_active_staff: an active user of the organization (users.organization_id). */
    public static function activeStaff(int $userId): bool
    {
        return DB::table('users')->where('id', $userId)->where('status', 'active')
            ->where('organization_id', TenantContext::current()->require())->exists();
    }
}
