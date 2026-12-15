<?php

namespace App\Models;

use App\Enums\InvoicePeriod;
use App\Enums\InvoiceStatus;
use App\Models\Concerns\PreventsDeletion;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table `platform_invoices` (D-115, super admin step C): an invoice the platform issues to an organization for
 * a plan period and, once, the set-up fee. Platform records written only by a platform admin; not tenant-scoped.
 * Status issued → paid (payments reach the total) or void (no payment recorded). Never deleted. "Overdue" is
 * derived: issued and the due date has passed. VAT not applicable (D-115).
 */
class PlatformInvoice extends BaseModel
{
    use PreventsDeletion;

    public const STATUSES = ['issued', 'paid', 'void'];

    protected $table = 'platform_invoices';

    /** organization_id is set explicitly; PlatformBilling writes every column with forceFill, never from a request. */
    protected $fillable = ['number', 'plan_id', 'period', 'period_start', 'period_end', 'issue_date', 'due_date', 'currency',
        'total', 'status', 'notes', 'issued_by', 'voided_by', 'voided_at', 'void_reason'];

    protected function casts(): array
    {
        return ['period' => InvoicePeriod::class, 'status' => InvoiceStatus::class, 'period_start' => 'date:Y-m-d', 'period_end' => 'date:Y-m-d', 'issue_date' => 'date:Y-m-d',
            'due_date' => 'date:Y-m-d', 'voided_at' => 'datetime', 'total' => 'decimal:2'];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PlatformInvoiceLine::class, 'invoice_id')->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PlatformInvoicePayment::class, 'invoice_id')->orderBy('id');
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'issued_by');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'voided_by');
    }
}
