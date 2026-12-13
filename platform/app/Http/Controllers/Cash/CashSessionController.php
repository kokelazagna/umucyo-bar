<?php

namespace App\Http\Controllers\Cash;

use App\Actions\Cash\CloseCashSession;
use App\Actions\Cash\OpenCashSession;
use App\Actions\Cash\RecordCashMovement;
use App\Enums\CashTransactionType;
use App\Http\Controllers\Catalog\PerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cash\CashMovementRequest;
use App\Http\Requests\Cash\CloseCashSessionRequest;
use App\Http\Requests\Cash\OpenCashSessionRequest;
use App\Http\Resources\RowResource;
use App\Models\CashSession;
use App\Models\CashTransaction;
use App\Services\CashLedger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Cash management (W18–W20): the till is opened with an opening balance,
 * every cash movement is a cash_transactions row (CashLedger), and the
 * session is closed with the counted cash. Legacy cash_controller.php and
 * cash_service.php. Route middleware: auth:sanctum + tenant + can:cash.operate
 * (deposits and withdrawals: can:cash.deposit_withdraw).
 */
class CashSessionController extends Controller
{
    public function __construct(private readonly CashLedger $ledger) {}

    /** Legacy get_cash_history: the sessions, newest first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', CashSession::class);

        return RowResource::collection(CashSession::query()
            ->select('cash_sessions.*', 'ou.full_name as opened_name')
            ->leftJoin('users as ou', 'ou.id', '=', 'cash_sessions.opened_by')
            ->orderByDesc('cash_sessions.id')
            ->paginate(PerPage::from($request)));
    }

    /**
     * Legacy cash_index: the open session with its summary, or none plus the
     * suggested opening balance (cash counted when the last session closed).
     */
    public function current(): JsonResponse
    {
        Gate::authorize('viewAny', CashSession::class);
        $open = $this->ledger->openSession();
        if ($open === null) {
            $last = CashSession::query()->where('status', 'closed')->orderByDesc('id')->first();

            return response()->json(['data' => null, 'suggested_opening' => $last?->getRawOriginal('counted_closing') ?? '0.00']);
        }

        return response()->json(['data' => (new RowResource($this->detail($open->id)))->resolve(),
            'summary' => $this->ledger->summary($open)->toArray()]);
    }

    /** Legacy cash_session: the session, its summary and its movements (newest first). */
    public function show(Request $request, int $session): JsonResponse
    {
        $record = $this->detail($session);
        Gate::authorize('view', $record);
        $transactions = CashTransaction::query()
            ->select('cash_transactions.*', 'u.full_name')
            ->leftJoin('users as u', 'u.id', '=', 'cash_transactions.recorded_by')
            ->where('cash_transactions.cash_session_id', $record->id)
            ->orderByDesc('cash_transactions.id');
        // Free-text search over this session's movements (2026-12-10): description, kind, who recorded it.
        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $like = '%'.$search.'%';
            $transactions->where(fn (Builder $q) => $q->where('cash_transactions.description', 'like', $like)
                ->orWhere('cash_transactions.txn_type', 'like', $like)
                ->orWhere('cash_transactions.reference_type', 'like', $like)
                ->orWhere('u.full_name', 'like', $like));
        }
        $transactions = $transactions->paginate(PerPage::from($request));

        return response()->json([
            'data' => (new RowResource($record))->resolve(),
            'summary' => $this->ledger->summary($record)->toArray(),
            'transactions' => RowResource::collection($transactions)->response()->getData(true),
        ]);
    }

    public function open(OpenCashSessionRequest $request, OpenCashSession $open): JsonResponse
    {
        Gate::authorize('open', CashSession::class);
        $session = $open($request->text('opening_balance'), $request->user()->id);

        return (new RowResource($this->detail($session->id)))->response()->setStatusCode(201);
    }

    public function close(CloseCashSessionRequest $request, int $session, CloseCashSession $close): JsonResponse
    {
        Gate::authorize('close', CashSession::query()->findOrFail($session));
        $result = $close($session, $request->text('counted'), $request->notes(), $request->user()->id);

        return response()->json(['data' => (new RowResource($this->detail($session)))->resolve(),
            'expected' => $result['expected'], 'variance' => $result['variance']]);
    }

    public function deposit(CashMovementRequest $request, int $session, RecordCashMovement $record): JsonResponse
    {
        return $this->move($request, $session, $record, CashTransactionType::Deposit);
    }

    public function withdraw(CashMovementRequest $request, int $session, RecordCashMovement $record): JsonResponse
    {
        return $this->move($request, $session, $record, CashTransactionType::OwnerWithdrawal);
    }

    private function move(CashMovementRequest $request, int $session, RecordCashMovement $record, CashTransactionType $type): JsonResponse
    {
        Gate::authorize('move', CashSession::query()->findOrFail($session));
        $txn = $record($session, $type, $request->amount(), $request->description(), $request->user()->id);

        return (new RowResource($txn->refresh()))->response()->setStatusCode(201);
    }

    /** Legacy find_cash_session. */
    private function detail(int $id): CashSession
    {
        return CashSession::query()
            ->select('cash_sessions.*', 'ou.full_name as opened_name', 'cu.full_name as closed_name')
            ->leftJoin('users as ou', 'ou.id', '=', 'cash_sessions.opened_by')
            ->leftJoin('users as cu', 'cu.id', '=', 'cash_sessions.closed_by')
            ->whereKey($id)
            ->firstOrFail();
    }
}
