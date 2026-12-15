<?php

namespace App\Support\Billing;

use App\Models\Organization;
use App\Models\OrganizationSubscription;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\PlatformInvoiceLine;
use App\Models\PlatformInvoicePayment;
use App\Services\AuditLogger;
use App\Services\Money;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Super admin step C (D-115): billing records kept by hand. One workflow = one transaction with row locks.
 *
 * - An invoice has a plan line (the plan's monthly or yearly price for one period) and/or the set-up fee
 *   (PlatformSettings, default D-109), charged once per organization. Plan periods of one organization never
 *   overlap (no duplicate invoice). VAT not applicable.
 * - Payments are recorded by a platform admin (the app's payment methods); never above the balance.
 * - When the recorded payments reach the total, the invoice is paid and, for a plan line, the subscription
 *   becomes Active on that plan and "paid until" moves to the period end (never backwards).
 * - Voiding: an invoice only while it has no recorded payment; a payment at any time (a paid invoice goes
 *   back to issued; the subscription is left as it is and the admin reviews it).
 * - Overdue (issued, due date passed) is derived; markOverdue() sets those subscriptions to Past due.
 *   Access is still blocked only by Suspend (Q5).
 *
 * Organization events are written to that organization's audit log with no tenant user, like the other
 * platform actions (OrganizationAdminController::PLATFORM_ORGANIZATION_ACTIONS).
 */
class PlatformBilling
{
    public function __construct(private readonly AuditLogger $audit, private readonly PlatformSettings $settings) {}

    /** @param array{organization_id:int, plan_id?:int|null, period?:string|null, period_start?:string|null, setup_fee?:bool, due_date?:string|null, notes?:string|null} $data */
    public function issue(array $data, int $adminId): PlatformInvoice
    {
        return DB::transaction(function () use ($data, $adminId) {
            $org = Organization::query()->lockForUpdate()->findOrFail($data['organization_id']);
            $today = CarbonImmutable::today();
            $lines = [];
            $plan = null;
            $start = $end = null;
            $period = $data['period'] ?? null;

            if (! empty($data['plan_id'])) {
                $plan = Plan::query()->where('status', 'active')->find($data['plan_id']);
                if ($plan === null) {
                    throw ValidationException::withMessages(['plan_id' => ['Choose an active plan.']]);
                }
                if (! in_array($period, ['month', 'year'], true)) {
                    throw ValidationException::withMessages(['period' => ['Choose a month or a year.']]);
                }
                $price = $period === 'month' ? $plan->price_monthly : $plan->price_yearly;
                if ($price === null) {
                    throw ValidationException::withMessages(['plan_id' => ['This plan has no '.($period === 'month' ? 'monthly' : 'yearly').' price. Add it on the Plans page.']]);
                }
                $start = isset($data['period_start']) && $data['period_start'] !== ''
                    ? CarbonImmutable::createFromFormat('!Y-m-d', $data['period_start'])
                    : $this->nextStart($org->id, $today);
                $end = ($period === 'month' ? $start->addMonthNoOverflow() : $start->addYearNoOverflow())->subDay();
                $overlap = PlatformInvoice::query()->where('organization_id', $org->id)->where('status', '!=', 'void')
                    ->whereNotNull('period_start')->where('period_start', '<=', $end->toDateString())->where('period_end', '>=', $start->toDateString())
                    ->lockForUpdate()->value('number');
                if ($overlap !== null) {
                    throw ValidationException::withMessages(['period_start' => ["Invoice {$overlap} already covers part of this period."]]);
                }
                $lines[] = ['kind' => 'plan', 'description' => $plan->name.' plan, '.($period === 'month' ? 'monthly' : 'yearly').', '.$start->format('d M Y').' – '.$end->format('d M Y'),
                    'quantity' => 1, 'unit_price' => Money::of((string) $price), 'amount' => Money::of((string) $price)];
            }
            if (! empty($data['setup_fee'])) {
                $charged = PlatformInvoiceLine::query()->join('platform_invoices as i', 'i.id', '=', 'platform_invoice_lines.invoice_id')
                    ->where('i.organization_id', $org->id)->where('i.status', '!=', 'void')->where('platform_invoice_lines.kind', 'setup')
                    ->lockForUpdate()->value('i.number');
                if ($charged !== null) {
                    throw ValidationException::withMessages(['setup_fee' => ["The set-up fee is already on invoice {$charged}."]]);
                }
                $fee = Money::of((string) $this->settings->all()['setup_fee']);
                $lines[] = ['kind' => 'setup', 'description' => 'Set-up and training (once)', 'quantity' => 1, 'unit_price' => $fee, 'amount' => $fee];
            }
            $total = array_reduce($lines, fn (string $sum, array $l) => Money::add($sum, $l['amount']), '0');
            if ($lines === [] || bccomp($total, '0', 2) <= 0) {
                throw ValidationException::withMessages(['plan_id' => ['Nothing to invoice: choose a priced plan or the set-up fee.']]);
            }
            $due = isset($data['due_date']) && $data['due_date'] !== ''
                ? CarbonImmutable::createFromFormat('!Y-m-d', $data['due_date'])
                : $today->addDays((int) $this->settings->all()['due_days']);
            if ($due->lessThan($today)) {
                throw ValidationException::withMessages(['due_date' => ['The due date cannot be before today.']]);
            }

            $invoice = new PlatformInvoice;
            $invoice->forceFill([
                'number' => $this->nextNumber($today), 'organization_id' => $org->id, 'plan_id' => $plan?->id,
                'period' => $plan ? $period : null, 'period_start' => $start?->toDateString(), 'period_end' => $end?->toDateString(),
                'issue_date' => $today->toDateString(), 'due_date' => $due->toDateString(), 'currency' => config('billing.currency'),
                'total' => bcadd($total, '0', 2), 'status' => 'issued', 'notes' => $data['notes'] ?? null, 'issued_by' => $adminId,
            ])->save();
            foreach ($lines as $line) {
                (new PlatformInvoiceLine)->forceFill(['invoice_id' => $invoice->id, ...$line,
                    'unit_price' => bcadd($line['unit_price'], '0', 2), 'amount' => bcadd($line['amount'], '0', 2)])->save();
            }
            $this->log($org->id, 'invoice_issued', "{$invoice->number}, ".bcadd($total, '0', 0).' RWF, due '.$due->toDateString(), $adminId);

            return $invoice;
        });
    }

    /** @param array{paid_on:string, amount:int|string, method:string, reference?:string|null} $data */
    public function recordPayment(int $invoiceId, array $data, int $adminId): PlatformInvoicePayment
    {
        return DB::transaction(function () use ($invoiceId, $data, $adminId) {
            $invoice = PlatformInvoice::query()->lockForUpdate()->findOrFail($invoiceId);
            if ($invoice->status->value !== 'issued') {
                throw new ConflictHttpException($invoice->status->value === 'paid' ? 'This invoice is already paid.' : 'This invoice is void.');
            }
            $amount = Money::of((string) $data['amount']);
            $balance = $this->balance($invoice);
            if (bccomp($amount, '0', 2) <= 0 || bccomp($amount, $balance, 2) > 0) {
                throw ValidationException::withMessages(['amount' => ['Enter an amount between 1 and the balance, '.number_format((float) $balance, 0).' RWF.']]);
            }
            // A double submission of the same payment within a minute is refused (no duplicate financial record).
            $twin = PlatformInvoicePayment::query()->where('invoice_id', $invoice->id)->where('status', 'recorded')
                ->where('amount', bcadd($amount, '0', 2))->where('paid_on', $data['paid_on'])->where('method', $data['method'])
                ->where('reference', $data['reference'] ?? null)->where('created_at', '>=', now()->subMinute())->exists();
            if ($twin) {
                throw new ConflictHttpException('This payment was just recorded.');
            }
            $payment = new PlatformInvoicePayment;
            $payment->forceFill(['invoice_id' => $invoice->id, 'paid_on' => $data['paid_on'], 'amount' => bcadd($amount, '0', 2),
                'method' => $data['method'], 'reference' => $data['reference'] ?? null, 'status' => 'recorded', 'recorded_by' => $adminId])->save();
            $this->log($invoice->organization_id, 'invoice_payment', "{$invoice->number}, ".bcadd($amount, '0', 0)." RWF by {$data['method']}", $adminId);

            if (bccomp(Money::sub($balance, $amount), '0', 2) === 0) {
                $invoice->forceFill(['status' => 'paid'])->save();
                $this->renew($invoice, $adminId);
            }

            return $payment;
        });
    }

    public function voidInvoice(int $invoiceId, string $reason, int $adminId): PlatformInvoice
    {
        return DB::transaction(function () use ($invoiceId, $reason, $adminId) {
            $invoice = PlatformInvoice::query()->lockForUpdate()->findOrFail($invoiceId);
            if ($invoice->status->value === 'void') {
                throw new ConflictHttpException('This invoice is already void.');
            }
            if ($invoice->payments()->where('status', 'recorded')->exists()) {
                throw new ConflictHttpException('Void its payments first: an invoice with a recorded payment cannot be voided.');
            }
            $invoice->forceFill(['status' => 'void', 'voided_by' => $adminId, 'voided_at' => now(), 'void_reason' => $reason])->save();
            $this->log($invoice->organization_id, 'invoice_void', "{$invoice->number}: {$reason}", $adminId);

            return $invoice;
        });
    }

    public function voidPayment(int $paymentId, string $reason, int $adminId): PlatformInvoicePayment
    {
        return DB::transaction(function () use ($paymentId, $reason, $adminId) {
            $payment = PlatformInvoicePayment::query()->findOrFail($paymentId);
            $invoice = PlatformInvoice::query()->lockForUpdate()->findOrFail($payment->invoice_id);
            $payment = PlatformInvoicePayment::query()->lockForUpdate()->findOrFail($paymentId);
            if ($payment->status->value === 'void') {
                throw new ConflictHttpException('This payment is already void.');
            }
            $payment->forceFill(['status' => 'void', 'voided_by' => $adminId, 'voided_at' => now(), 'void_reason' => $reason])->save();
            $reopened = $invoice->status->value === 'paid';
            if ($reopened) {
                $invoice->forceFill(['status' => 'issued'])->save();
            }
            $this->log($invoice->organization_id, 'invoice_payment_void', "{$invoice->number}, ".bcadd((string) $payment->amount, '0', 0)." RWF: {$reason}"
                .($reopened ? '; invoice back to issued, subscription unchanged' : ''), $adminId);

            return $payment;
        });
    }

    /** Subscriptions (trial or active) of organizations with an overdue issued invoice become Past due. */
    public function markOverdue(): int
    {
        $today = CarbonImmutable::today()->toDateString();
        $orgs = PlatformInvoice::query()->where('status', 'issued')->where('due_date', '<', $today)->distinct()->pluck('organization_id');
        $count = 0;
        foreach ($orgs as $orgId) {
            $count += DB::transaction(function () use ($orgId, $today) {
                $sub = OrganizationSubscription::query()->where('organization_id', $orgId)->lockForUpdate()->first();
                if ($sub === null || ! in_array($sub->status->value, ['trial', 'active'], true)) {
                    return 0;
                }
                $number = PlatformInvoice::query()->where('organization_id', $orgId)->where('status', 'issued')
                    ->where('due_date', '<', $today)->orderBy('due_date')->value('number');
                $before = $sub->status->value;
                $sub->forceFill(['status' => 'past_due'])->save();
                $this->log($orgId, 'subscription_update', "status past_due (was {$before}): invoice {$number} overdue", null);

                return 1;
            });
        }

        return $count;
    }

    /** Total minus the recorded payments, as a decimal string. */
    public function balance(PlatformInvoice $invoice): string
    {
        $paid = (string) (PlatformInvoicePayment::query()->where('invoice_id', $invoice->id)->where('status', 'recorded')->sum('amount') ?: '0');

        return bcsub(Money::of((string) $invoice->total), Money::of($paid), 2);
    }

    /** Default start of the next plan period: the day after "paid until" (or the latest invoiced period), else today. */
    public function nextStart(int $orgId, CarbonImmutable $today): CarbonImmutable
    {
        $paidUntil = OrganizationSubscription::query()->where('organization_id', $orgId)->value('current_period_ends_at');
        $invoiced = PlatformInvoice::query()->where('organization_id', $orgId)->where('status', '!=', 'void')->max('period_end');
        $last = collect([$paidUntil, $invoiced])->filter()->map(fn ($d) => CarbonImmutable::parse(substr((string) $d, 0, 10)))->max();

        return $last !== null && $last->greaterThanOrEqualTo($today) ? $last->addDay() : $today;
    }

    private function renew(PlatformInvoice $invoice, int $adminId): void
    {
        if ($invoice->plan_id === null || $invoice->period_end === null) {
            return;
        }
        $sub = OrganizationSubscription::query()->where('organization_id', $invoice->organization_id)->lockForUpdate()->first()
            ?? (new OrganizationSubscription)->forceFill(['organization_id' => $invoice->organization_id]);
        $before = $sub->exists ? $sub->status->value : 'none';
        $end = $invoice->period_end->format('Y-m-d');
        $current = $sub->current_period_ends_at?->format('Y-m-d');
        $sub->forceFill(['plan_id' => $invoice->plan_id, 'status' => 'active',
            'current_period_ends_at' => $current !== null && $current > $end ? $current : $end, 'updated_by' => $adminId])->save();
        $this->log($invoice->organization_id, 'subscription_update', "status active (was {$before}), paid until {$sub->current_period_ends_at->format('Y-m-d')}: invoice {$invoice->number} paid", $adminId);
    }

    private function nextNumber(CarbonImmutable $today): string
    {
        $prefix = config('billing.number_prefix').'-'.$today->format('Y').'-';
        $last = PlatformInvoice::query()->where('number', 'like', $prefix.'%')->orderByDesc('number')->lockForUpdate()->value('number');

        return $prefix.str_pad((string) ($last === null ? 1 : ((int) substr($last, strlen($prefix))) + 1), 4, '0', STR_PAD_LEFT);
    }

    private function log(int $orgId, string $action, string $details, ?int $adminId): void
    {
        TenantContext::current()->runFor($orgId, fn () => $this->audit->record($action, null, 'organization', $orgId,
            $details.($adminId ? '; platform_admin_id: '.$adminId : '; by the daily billing check')));
    }
}
