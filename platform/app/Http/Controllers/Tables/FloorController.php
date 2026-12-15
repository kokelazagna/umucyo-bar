<?php

namespace App\Http\Controllers\Tables;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tables\AreaRequest;
use App\Http\Requests\Tables\TableRequest;
use App\Http\Resources\RowResource;
use App\Models\BarArea;
use App\Models\BarTable;
use App\Models\Organization;
use App\Services\AuditLogger;
use App\Support\Catalog\DatabaseErrors;
use App\Support\Tables\WaiterTables;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * The floor: service areas and tables (legacy table_model.php get_all_areas /
 * get_floor_tables, settings_controller.php area and table actions).
 *
 * D-126: area names and table codes are unique inside one organization. `bar_tables` has no organization column
 * (its index is per area), so saveTable() keeps a code unique across all areas of the bar.
 */
class FloorController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Legacy get_all_areas: ordered by sort_order, name; `active=1` for the floor view. */
    public function areas(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', BarArea::class);
        $query = BarArea::query()->orderBy('sort_order')->orderBy('name');
        if ($request->boolean('active')) {
            $query->where('active', 1);
        }

        return response()->json(['data' => $query->get()->map(fn (BarArea $area) => (new RowResource($area))->resolve())->all()]);
    }

    public function storeArea(AreaRequest $request): JsonResponse
    {
        Gate::authorize('create', BarArea::class);
        $data = $request->areaData();
        try {
            $area = BarArea::create(['name' => $data['name'], 'sort_order' => $data['sort_order'], 'active' => true]);
        } catch (QueryException $e) {
            throw DatabaseErrors::isDuplicate($e) ? ValidationException::withMessages(['name' => 'That area name already exists.']) : $e;
        }
        $this->audit->record('area_create', $request->user()->id, 'bar_area', $area->id, 'Area "'.$data['name'].'" added.');

        return response()->json(['data' => (new RowResource($area->refresh()))->resolve()], 201);
    }

    public function updateArea(AreaRequest $request, int $area): JsonResponse
    {
        $record = BarArea::query()->findOrFail($area);
        Gate::authorize('update', $record);
        $data = $request->areaData();
        try {
            $record->fill($data)->save();
        } catch (QueryException $e) {
            throw DatabaseErrors::isDuplicate($e) ? ValidationException::withMessages(['name' => 'That area name already exists.']) : $e;
        }
        $this->audit->record('area_update', $request->user()->id, 'bar_area', $record->id, 'Area updated to "'.$data['name'].'".');

        return response()->json(['data' => (new RowResource($record->refresh()))->resolve()]);
    }

    /** Legacy get_floor_tables: each table with its area, open session, waiter, open bill and draft rounds; plus the active staff. */
    public function tables(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', BarTable::class);
        $organization = TenantContext::current()->require();
        $rows = DB::table('bar_tables as t')
            ->join('bar_areas as a', 'a.id', '=', 't.area_id')
            ->leftJoin('table_sessions as s', fn ($join) => $join->on('s.table_id', '=', 't.id')->where('s.status', 'open'))
            ->leftJoin('users as w', 'w.id', '=', 's.assigned_waiter_id')
            ->leftJoin('sales as o', fn ($join) => $join->on('o.table_session_id', '=', 's.id')->where('o.status', 'open'))
            ->where('a.organization_id', $organization)
            ->when(WaiterTables::restricted(), function ($q) { // D-105: a waiter sees only their tables (and tabs assigned to them)
                $me = (int) auth()->id();
                $q->where(fn ($w) => $w->whereIn('t.id', WaiterTables::tableIds($me) ?: [0])->orWhere('s.assigned_waiter_id', $me));
            })
            ->select('t.*', 'a.name as area_name', 'a.sort_order as area_sort', 's.id as session_id', 's.status as session_status',
                's.opened_at as session_opened_at', 'w.full_name as waiter_name', 'o.id as sale_id', 'o.receipt_no as sale_receipt',
                'o.subtotal as sale_subtotal', 'o.discount as sale_discount', 'o.total_amount as sale_total', 'o.amount_paid as sale_paid')
            ->selectRaw("(SELECT COUNT(*) FROM orders ord WHERE ord.table_session_id = s.id AND ord.state = 'draft') AS draft_orders")
            ->orderBy('a.sort_order')->orderBy('a.name')->orderByDesc('t.created_at')->orderByDesc('t.id')
            ->get();
        $staff = DB::table('users')->where('status', 'active')->where('organization_id', $organization)
            ->orderBy('full_name')->get(['id', 'full_name', 'role_id']);

        // D-105: the waiters (role `waiter`) and who is assigned where, for the floor tiles and the open-tab picker.
        $assignments = DB::table('waiter_assignments as wa')->join('users as u', 'u.id', '=', 'wa.user_id')
            ->where('wa.organization_id', $organization)->orderBy('u.full_name')->orderBy('wa.id')
            ->get(['wa.id', 'wa.user_id', 'u.full_name', 'wa.area_id', 'wa.table_id']);

        return response()->json(['data' => $rows->all(), 'staff' => $staff->all(),
            'waiters' => WaiterTables::waiters(), 'assignments' => $assignments->all()]);
    }

    public function storeTable(TableRequest $request): JsonResponse
    {
        Gate::authorize('create', BarTable::class);
        $data = $request->tableData();
        $this->ensureArea($data['area_id']);
        try {
            $table = $this->saveTable(new BarTable(['status' => 'available']), [...$data, 'active' => true]);
        } catch (QueryException $e) {
            throw DatabaseErrors::isDuplicate($e) ? ValidationException::withMessages(['code' => 'That table code already exists.']) : $e;
        }
        $this->audit->record('table_create', $request->user()->id, 'bar_table', $table->id, 'Table '.$data['code'].' added.');

        return response()->json(['data' => (new RowResource($table->refresh()))->resolve()], 201);
    }

    public function updateTable(TableRequest $request, int $table): JsonResponse
    {
        $record = BarTable::query()->whereKey($table)->whereHas('area')->firstOrFail();
        Gate::authorize('update', $record);
        $data = $request->tableData();
        $this->ensureArea($data['area_id']);
        try {
            $this->saveTable($record, $data);
        } catch (QueryException $e) {
            throw DatabaseErrors::isDuplicate($e) ? ValidationException::withMessages(['code' => 'That table code already exists.']) : $e;
        }
        $this->audit->record('table_update', $request->user()->id, 'bar_table', $record->id, 'Table '.$data['code'].' updated.');

        return response()->json(['data' => (new RowResource($record->refresh()))->resolve()]);
    }

    /** The organization row is locked, so two requests cannot take the same code in two areas at the same moment. */
    private function saveTable(BarTable $table, array $data): BarTable
    {
        return DB::transaction(function () use ($table, $data) {
            Organization::query()->whereKey(TenantContext::current()->require())->lockForUpdate()->firstOrFail();
            if (BarTable::query()->where('code', $data['code'])->whereKeyNot($table->id ?? 0)->whereHas('area')->exists()) {
                throw ValidationException::withMessages(['code' => 'That table code already exists.']);
            }
            $table->fill($data)->save();

            return $table;
        });
    }

    /** The area must belong to the current organization (legacy S1 tenant check). */
    private function ensureArea(int $areaId): void
    {
        if (! BarArea::query()->whereKey($areaId)->exists()) {
            throw ValidationException::withMessages(['area_id' => 'Choose a service area for the table.']);
        }
    }
}
