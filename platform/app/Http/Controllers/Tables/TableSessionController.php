<?php

namespace App\Http\Controllers\Tables;

use App\Actions\Tables\AddDraftItem;
use App\Actions\Tables\CloseEmptyTab;
use App\Actions\Tables\MergeTabs;
use App\Actions\Tables\OpenTab;
use App\Actions\Tables\ServeRound;
use App\Actions\Tables\SettleTab;
use App\Actions\Tables\TransferTab;
use App\Actions\Tables\UpdateDraftItem;
use App\Actions\Tables\VoidServedItem;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tables\AddDraftItemRequest;
use App\Http\Requests\Tables\SettleTabRequest;
use App\Http\Requests\Tables\TabRequest;
use App\Http\Resources\RowResource;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\TableSession;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Table tabs (W12–W17, legacy table_controller.php + table_service.php):
 * open tabs, the tab detail, opening, draft rounds, serve, settle, close,
 * and the manager actions void, transfer and merge. Every write answers the
 * tab detail (U7). Cost columns only for owner and manager (P-036, as P-030).
 */
class TableSessionController extends Controller
{
    private const COST = ['unit_cost' => 0, 'cost_total' => 0, 'unit_cost_snapshot' => 0];

    /** Legacy get_open_tabs: every open session with its open bill and balance, newest first. */
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', TableSession::class);
        $rows = DB::table('table_sessions as s')
            ->join('bar_tables as t', 't.id', '=', 's.table_id')
            ->join('bar_areas as a', 'a.id', '=', 't.area_id')
            ->leftJoin('users as w', 'w.id', '=', 's.assigned_waiter_id')
            ->leftJoin('sales as o', fn ($join) => $join->on('o.table_session_id', '=', 's.id')->where('o.status', 'open'))
            ->where('s.status', 'open')->where('s.organization_id', TenantContext::current()->require())
            ->select('s.id as session_id', 's.opened_at', 's.assigned_waiter_id', 'w.full_name as waiter_name', 't.code as table_code',
                't.id as table_id', 'a.name as area_name', 'o.id as sale_id', 'o.receipt_no', 'o.sale_date', 'o.subtotal', 'o.discount',
                'o.total_amount', 'o.amount_paid')
            ->selectRaw('(o.total_amount - o.amount_paid) AS balance, TIMESTAMPDIFF(MINUTE, s.opened_at, NOW()) AS open_minutes')
            ->orderByDesc('s.opened_at')->orderByDesc('s.id')->get();

        return response()->json(['data' => $rows->all()]);
    }

    public function show(TabRequest $request): JsonResponse
    {
        $session = $this->session($request, 'view');

        return $this->detail($session->id);
    }

    public function open(TabRequest $request, OpenTab $open): JsonResponse
    {
        Gate::authorize('create', TableSession::class);
        $session = $open($request->postInt('table_id'), $request->postInt('waiter_id'), $request->user()->id);

        return $this->detail($session->id, 201);
    }

    public function addItem(AddDraftItemRequest $request, AddDraftItem $add): JsonResponse
    {
        $session = $this->session($request, 'serve');
        $add($session->id, $request->postInt('product_id'), $request->postInt('unit_id'), $request->postInt('quantity'),
            $request->user()->id, $request->clientId());

        return $this->detail($session->id, 201);
    }

    public function updateItem(TabRequest $request, UpdateDraftItem $update): JsonResponse
    {
        $session = $this->session($request, 'serve');
        $update($session->id, (int) $request->route('item'), $request->postInt('quantity'));

        return $this->detail($session->id);
    }

    public function removeItem(TabRequest $request, UpdateDraftItem $update): JsonResponse
    {
        $session = $this->session($request, 'serve');
        $update($session->id, (int) $request->route('item'), 0);

        return $this->detail($session->id);
    }

    public function clearDraft(TabRequest $request, UpdateDraftItem $update): JsonResponse
    {
        $session = $this->session($request, 'serve');
        $update->clear($session->id);

        return $this->detail($session->id);
    }

    public function serve(TabRequest $request, ServeRound $serve): JsonResponse
    {
        $session = $this->session($request, 'serve');
        $result = $serve($session->id, $request->user()->id);

        return $this->detail($session->id, 200, ['served' => $result['served'], 'sale_id' => $result['sale']->id, 'receipt_no' => $result['sale']->receipt_no]);
    }

    public function settle(SettleTabRequest $request, SettleTab $settle): JsonResponse
    {
        $session = $this->session($request, 'serve');
        $isManager = Gate::allows('sales.discount');
        $result = $settle($request->settlement($isManager), $session->id, $request->user()->id, $isManager);

        return $this->detail($session->id, 200, ['settlement' => [
            'sale_id' => $result['sale']->id, 'receipt_no' => $result['sale']->receipt_no, 'total' => $result['total'],
            'paid' => $result['paid'], 'credit' => $result['credit'], 'outstanding' => $result['outstanding'], 'closed' => $result['closed'],
        ]]);
    }

    public function close(TabRequest $request, CloseEmptyTab $close): JsonResponse
    {
        $session = $this->session($request, 'serve');
        $close($session->id, $request->user()->id);

        return $this->detail($session->id);
    }

    public function void(TabRequest $request, VoidServedItem $void): JsonResponse
    {
        $session = $this->session($request, 'manage');
        $void($session->id, $request->postInt('sale_item_id'), $request->text('reason'), $request->user()->id);

        return $this->detail($session->id);
    }

    public function transfer(TabRequest $request, TransferTab $transfer): JsonResponse
    {
        $session = $this->session($request, 'manage');
        $transfer($session->id, $request->postInt('target_table_id'), $request->text('reason'), $request->user()->id);

        return $this->detail($session->id);
    }

    /** The URL session is the TARGET; source_session_id is merged into it (legacy table_merge). */
    public function merge(TabRequest $request, MergeTabs $merge): JsonResponse
    {
        $session = $this->session($request, 'manage');
        $merge($request->postInt('source_session_id'), $session->id, $request->text('reason'), $request->user()->id);

        return $this->detail($session->id);
    }

    private function session(TabRequest $request, string $ability): TableSession
    {
        $session = TableSession::query()->findOrFail($request->sessionId());
        Gate::authorize($ability, $session);

        return $session;
    }

    /**
     * Legacy get_session_view: the session with its table and area, the open
     * bill (active lines, payments), the draft lines and the rounds.
     *
     * @param  array<string, mixed>  $extra
     */
    private function detail(int $sessionId, int $status = 200, array $extra = []): JsonResponse
    {
        $withCost = Gate::allows('sales.view_cost');
        $strip = fn (array $row): array => $withCost ? $row : array_diff_key($row, self::COST);
        $session = TableSession::query()
            ->select('table_sessions.*', 't.code as table_code', 't.area_id', 'a.name as area_name', 'w.full_name as waiter_name')
            ->join('bar_tables as t', 't.id', '=', 'table_sessions.table_id')
            ->join('bar_areas as a', 'a.id', '=', 't.area_id')
            ->leftJoin('users as w', 'w.id', '=', 'table_sessions.assigned_waiter_id')
            ->whereKey($sessionId)->firstOrFail();

        $sale = Sale::query()->where('table_session_id', $sessionId)->where('status', 'open')->orderByDesc('id')->first();
        $bill = null;
        if ($sale !== null) {
            $items = DB::table('sale_items as si')
                ->join('products as p', 'p.id', '=', 'si.product_id')
                ->join('product_units as u', 'u.id', '=', 'si.unit_id')
                ->where('si.sale_id', $sale->id)->where('si.line_status', 'active')->orderBy('si.id')
                ->get(['si.*', 'p.name as product_name', 'p.base_unit', 'u.unit_name'])
                ->map(fn ($row) => $strip((array) $row))->all();
            $payments = Payment::query()->where('sale_id', $sale->id)->orderBy('id')->get()
                ->map(fn (Payment $payment) => (new RowResource($payment))->resolve())->all();
            $bill = [...(new RowResource($sale))->resolve(), 'items' => $items, 'payments' => $payments];
        }
        $organization = TenantContext::current()->require();
        $drafts = DB::table('order_items as oi')
            ->join('orders as ord', fn ($join) => $join->on('ord.id', '=', 'oi.order_id')->where('ord.state', 'draft'))
            ->join('products as p', 'p.id', '=', 'oi.product_id')
            ->join('product_units as u', 'u.id', '=', 'oi.unit_id')
            ->where('ord.table_session_id', $sessionId)->where('ord.organization_id', $organization)->orderBy('oi.id')
            ->get(['oi.*', 'ord.id as order_id', 'p.name as product_name', 'p.base_unit', 'u.unit_name'])
            ->map(fn ($row) => $strip((array) $row))->all();
        $rounds = DB::table('orders as o')
            ->leftJoin('users as u', 'u.id', '=', 'o.created_by')
            ->leftJoin('order_items as oi', fn ($join) => $join->on('oi.order_id', '=', 'o.id')->where('oi.state', 'served'))
            ->where('o.table_session_id', $sessionId)->where('o.organization_id', $organization)
            ->groupBy('o.id')->orderBy('o.id')
            ->get([DB::raw('o.*'), DB::raw('MAX(u.full_name) AS created_by_name'), DB::raw('COUNT(oi.id) AS item_count')])->all();

        return response()->json(['data' => [...(new RowResource($session))->resolve(), 'sale' => $bill, 'draft_items' => $drafts, 'orders' => $rounds], ...$extra], $status);
    }
}
