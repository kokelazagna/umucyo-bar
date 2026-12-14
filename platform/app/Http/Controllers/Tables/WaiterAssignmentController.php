<?php

namespace App\Http\Controllers\Tables;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Support\Tables\Floor;
use App\Support\Tables\WaiterTables;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * D-105 waiter assignments (WAITER_AREAS_PROPOSAL.md §4a), `settings.manage` (owner, manager) by route:
 * put a waiter on an area (every table in it) or on a single table, or take them off. Only active
 * members with the role `waiter`; areas, tables and waiters of another organization are refused like
 * missing ones (422). The organization always comes from the session. Every change is audited.
 */
class WaiterAssignmentController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->rows(), 'waiters' => WaiterTables::waiters()]);
    }

    public function store(Request $request): JsonResponse
    {
        $int = fn (string $key): int => is_scalar($request->input($key)) ? (int) $request->input($key) : 0;
        $userId = $int('user_id');
        $areaId = $int('area_id');
        $tableId = $int('table_id');
        if (! WaiterTables::isWaiter($userId)) {
            throw ValidationException::withMessages(['user_id' => 'Choose an active waiter.']);
        }
        if (($areaId > 0) === ($tableId > 0)) {
            throw ValidationException::withMessages(['area_id' => 'Choose either an area or a single table.']);
        }
        $organization = TenantContext::current()->require();
        if ($areaId > 0) {
            $area = DB::table('bar_areas')->where('organization_id', $organization)->where('id', $areaId)->first(['id', 'name', 'active']);
            if ($area === null || ! $area->active) {
                throw ValidationException::withMessages(['area_id' => 'Area not found or not active.']);
            }
            $label = 'area '.$area->name;
        } else {
            $table = Floor::table($tableId);
            if ($table === null || ! $table->active) {
                throw ValidationException::withMessages(['table_id' => 'Table not found or not active.']);
            }
            $label = 'table '.$table->code;
        }

        try {
            $id = DB::table('waiter_assignments')->insertGetId([
                'organization_id' => $organization,
                'user_id' => $userId,
                'area_id' => $areaId > 0 ? $areaId : null,
                'table_id' => $tableId > 0 ? $tableId : null,
                'assigned_by' => (int) $request->user()->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([$areaId > 0 ? 'area_id' : 'table_id' => 'This waiter is already assigned there.']);
        }
        $this->audit->record('waiter_assign', (int) $request->user()->id, 'waiter_assignment', (int) $id,
            'Waiter #'.$userId.' assigned to '.$label);

        return response()->json(['data' => $this->rows(), 'waiters' => WaiterTables::waiters()], 201);
    }

    public function destroy(Request $request, int $assignment): JsonResponse
    {
        $organization = TenantContext::current()->require();
        $row = DB::table('waiter_assignments')->where('organization_id', $organization)->where('id', $assignment)->first();
        abort_if($row === null, 404);
        DB::table('waiter_assignments')->where('organization_id', $organization)->where('id', $assignment)->delete();
        $this->audit->record('waiter_unassign', (int) $request->user()->id, 'waiter_assignment', $assignment,
            'Waiter #'.$row->user_id.' taken off '.($row->area_id !== null ? 'area #'.$row->area_id : 'table #'.$row->table_id));

        return response()->json(['data' => $this->rows(), 'waiters' => WaiterTables::waiters()]);
    }

    /** @return list<object> */
    private function rows(): array
    {
        return DB::table('waiter_assignments as wa')
            ->join('users as u', 'u.id', '=', 'wa.user_id')
            ->leftJoin('bar_areas as a', 'a.id', '=', 'wa.area_id')
            ->leftJoin('bar_tables as t', 't.id', '=', 'wa.table_id')
            ->where('wa.organization_id', TenantContext::current()->require())
            ->orderBy('u.full_name')->orderBy('wa.id')
            ->get(['wa.id', 'wa.user_id', 'u.full_name', 'wa.area_id', 'a.name as area_name', 'wa.table_id', 't.code as table_code', 'wa.created_at'])
            ->all();
    }
}
