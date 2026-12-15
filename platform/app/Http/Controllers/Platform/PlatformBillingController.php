<?php

namespace App\Http\Controllers\Platform;

use App\Models\PlatformInvoice;
use App\Models\PlatformInvoicePayment;
use App\Support\Billing\PlatformBilling;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Super admin step C (D-115): invoices and payments kept by hand, platform guard only. The rules live in
 * PlatformBilling; this controller validates input and shapes the answers. Platform records only: nothing
 * is read from a bar's business tables.
 */
class PlatformBillingController
{
    public const FILTERS = ['all', 'issued', 'overdue', 'paid', 'void'];

    public function __construct(private readonly PlatformBilling $billing) {}

    /** Invoices, newest first; status filter (overdue = issued and past due), organization, search; plus figures. */
    public function index(Request $request): JsonResponse
    {
        $status = (string) $request->query('status', 'all');
        if (! in_array($status, self::FILTERS, true)) {
            throw ValidationException::withMessages(['status' => ['Choose all, issued, overdue, paid or void.']]);
        }
        [$from, $to] = $this->period($request);
        $today = CarbonImmutable::today()->toDateString();
        $query = PlatformInvoice::query()->with('organization:id,name');
        match ($status) {
            'overdue' => $query->where('status', 'issued')->where('due_date', '<', $today),
            'all' => null,
            default => $query->where('status', $status),
        };
        if ($request->filled('organization_id')) {
            $query->where('organization_id', (int) $request->query('organization_id'));
        }
        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $like = '%'.addcslashes(mb_substr($search, 0, 100), '%_\\').'%';
            $query->where(fn (Builder $q) => $q->where('number', 'like', $like)->orWhereHas('organization', fn ($o) => $o->where('name', 'like', $like)));
        }
        $page = $query->orderByDesc('id')->paginate(max(1, min(200, (int) $request->query('per_page', '25'))));
        $paid = DB::table('platform_invoice_payments')->where('status', 'recorded')->whereIn('invoice_id', $page->getCollection()->pluck('id'))
            ->groupBy('invoice_id')->pluck(DB::raw('SUM(amount)'), 'invoice_id');

        return response()->json([
            'data' => $page->getCollection()->map(fn (PlatformInvoice $i) => $this->row($i, (string) ($paid[$i->id] ?? '0')))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
            'summary' => $this->summary($from, $to, $request->filled('organization_id') ? (int) $request->query('organization_id') : null),
            'period' => ['from' => $from, 'to' => $to],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = Validator::make($request->only(['organization_id', 'plan_id', 'period', 'period_start', 'setup_fee', 'due_date', 'notes']), [
            'organization_id' => ['required', 'integer', Rule::exists('organizations', 'id')],
            'plan_id' => ['nullable', 'integer'],
            'period' => ['nullable', Rule::in(['month', 'year'])],
            'period_start' => ['nullable', 'date_format:Y-m-d'],
            'setup_fee' => ['nullable', 'boolean'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], ['organization_id.exists' => 'Choose an organization.'])->validate();
        $invoice = $this->billing->issue($data, $this->admin());

        return response()->json(['data' => $this->detail($invoice->refresh())], 201);
    }

    public function show(int $invoice): JsonResponse
    {
        return response()->json(['data' => $this->detail(PlatformInvoice::query()->findOrFail($invoice))]);
    }

    public function pay(Request $request, int $invoice): JsonResponse
    {
        $data = Validator::make($request->only(['paid_on', 'amount', 'method', 'reference']), [
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'integer', 'min:1', 'max:100000000'],
            'method' => ['required', Rule::in(PlatformInvoicePayment::METHODS)],
            'reference' => ['nullable', 'string', 'max:100'],
        ], ['paid_on.before_or_equal' => 'The payment date cannot be in the future.', 'amount.integer' => 'Enter the amount in whole francs.'])->validate();
        $record = PlatformInvoice::query()->findOrFail($invoice);
        $this->billing->recordPayment($record->id, $data, $this->admin());

        return response()->json(['data' => $this->detail($record->refresh())], 201);
    }

    public function void(Request $request, int $invoice): JsonResponse
    {
        $reason = $this->reason($request);
        $record = PlatformInvoice::query()->findOrFail($invoice);

        return response()->json(['data' => $this->detail($this->billing->voidInvoice($record->id, $reason, $this->admin())->refresh())]);
    }

    public function voidPayment(Request $request, int $payment): JsonResponse
    {
        $reason = $this->reason($request);
        $record = PlatformInvoicePayment::query()->findOrFail($payment);
        $this->billing->voidPayment($record->id, $reason, $this->admin());

        return response()->json(['data' => $this->detail(PlatformInvoice::query()->findOrFail($record->invoice_id))]);
    }

    /** Invoice with lines, payments, balance and what the issue form needs for this organization. */
    public function detail(PlatformInvoice $i): array
    {
        $i->load(['organization:id,name,slug,status', 'lines', 'payments.recordedBy:id,full_name', 'issuedBy:id,full_name']);
        $paid = $i->payments->filter(fn ($p) => $p->status->value === 'recorded')->reduce(fn (string $s, $p) => bcadd($s, (string) $p->amount, 2), '0');

        return [
            ...$this->row($i, $paid),
            'organization' => ['id' => $i->organization->id, 'name' => $i->organization->name, 'slug' => $i->organization->slug, 'status' => $i->organization->status->value],
            'notes' => $i->notes,
            'issued_by' => $i->issuedBy?->full_name,
            'void_reason' => $i->void_reason,
            'voided_at' => $i->voided_at?->format('Y-m-d H:i:s'),
            'lines' => $i->lines->map(fn ($l) => ['kind' => $l->kind->value, 'description' => $l->description, 'quantity' => $l->quantity,
                'unit_price' => (int) $l->unit_price, 'amount' => (int) $l->amount])->values(),
            'payments' => $i->payments->map(fn ($p) => ['id' => $p->id, 'paid_on' => $p->paid_on->format('Y-m-d'), 'amount' => (int) $p->amount,
                'method' => $p->method->value, 'reference' => $p->reference, 'status' => $p->status->value, 'recorded_by' => $p->recordedBy?->full_name,
                'void_reason' => $p->void_reason, 'created_at' => $p->created_at?->format('Y-m-d H:i:s')])->values(),
            'vat_note' => config('billing.vat_note'),
        ];
    }

    private function row(PlatformInvoice $i, string $paid): array
    {
        $today = CarbonImmutable::today()->toDateString();
        $balance = $i->status->value === 'void' ? '0' : bcsub((string) $i->total, $paid, 2);

        return [
            'id' => $i->id, 'number' => $i->number, 'organization_id' => $i->organization_id, 'organization_name' => $i->organization?->name,
            'plan_id' => $i->plan_id, 'period' => $i->period?->value,
            'period_start' => $i->period_start?->format('Y-m-d'), 'period_end' => $i->period_end?->format('Y-m-d'),
            'issue_date' => $i->issue_date->format('Y-m-d'), 'due_date' => $i->due_date->format('Y-m-d'),
            'currency' => $i->currency, 'total' => (int) $i->total, 'paid' => (int) $paid, 'balance' => (int) $balance,
            'status' => $i->status->value, 'overdue' => $i->status->value === 'issued' && $i->due_date->format('Y-m-d') < $today,
        ];
    }

    /** Billing figures: outstanding and overdue now; invoiced (issue date) and collected (payment date) in the period. */
    private function summary(string $from, string $to, ?int $orgId): array
    {
        $today = CarbonImmutable::today()->toDateString();
        $invoices = DB::table('platform_invoices as i')->when($orgId, fn ($q) => $q->where('i.organization_id', $orgId));
        $paidPer = DB::table('platform_invoice_payments')->where('status', 'recorded')->groupBy('invoice_id')
            ->select('invoice_id', DB::raw('SUM(amount) AS paid'));
        $open = (clone $invoices)->where('i.status', 'issued')->leftJoinSub($paidPer, 'pp', 'pp.invoice_id', '=', 'i.id')
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(i.total - COALESCE(pp.paid, 0)), 0) AS balance,
                SUM(i.due_date < ?) AS overdue_n, COALESCE(SUM(CASE WHEN i.due_date < ? THEN i.total - COALESCE(pp.paid, 0) END), 0) AS overdue_balance', [$today, $today])
            ->first();
        $invoiced = (clone $invoices)->where('i.status', '!=', 'void')->whereBetween('i.issue_date', [$from, $to])
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(i.total), 0) AS total')->first();
        $collected = DB::table('platform_invoice_payments as p')->join('platform_invoices as i', 'i.id', '=', 'p.invoice_id')
            ->when($orgId, fn ($q) => $q->where('i.organization_id', $orgId))
            ->where('p.status', 'recorded')->whereBetween('p.paid_on', [$from, $to])
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(p.amount), 0) AS total')->first();

        return [
            'outstanding' => ['invoices' => (int) $open->n, 'amount' => (int) $open->balance],
            'overdue' => ['invoices' => (int) $open->overdue_n, 'amount' => (int) $open->overdue_balance],
            'invoiced' => ['invoices' => (int) $invoiced->n, 'amount' => (int) $invoiced->total],
            'collected' => ['payments' => (int) $collected->n, 'amount' => (int) $collected->total],
        ];
    }

    /** @return array{0: string, 1: string} default this month to today; at most one year; not after today. */
    private function period(Request $request): array
    {
        $today = CarbonImmutable::today();
        $read = function (string $key, CarbonImmutable $default) use ($request): CarbonImmutable {
            $value = $request->query($key);
            if ($value === null || $value === '') {
                return $default;
            }
            $date = is_string($value) ? CarbonImmutable::createFromFormat('!Y-m-d', $value) : false;
            if ($date === false || $date->format('Y-m-d') !== $value) {
                throw ValidationException::withMessages([$key => ['Use a date such as 2026-12-01.']]);
            }

            return $date;
        };
        $from = $read('from', $today->startOfMonth());
        $to = $read('to', $today);
        if ($from->greaterThan($to) || $to->greaterThan($today) || $from->diffInDays($to) > 366) {
            throw ValidationException::withMessages(['from' => ['Choose a period of at most one year that ends today or earlier.']]);
        }

        return [$from->toDateString(), $to->toDateString()];
    }

    private function reason(Request $request): string
    {
        return Validator::make($request->only(['reason']), ['reason' => ['required', 'string', 'min:3', 'max:255']],
            ['reason.required' => 'Give the reason.'])->validate()['reason'];
    }

    private function admin(): int
    {
        return (int) Auth::guard('platform')->id();
    }
}
