<?php

namespace App\Models;

use App\Enums\InvoicePaymentStatus;
use App\Enums\PaymentMethod;
use App\Models\Concerns\PreventsDeletion;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table `platform_invoice_payments` (D-115): a payment the platform admin records by hand (date, method,
 * reference). No money passes through the app. Recorded or void, never deleted.
 */
class PlatformInvoicePayment extends BaseModel
{
    use PreventsDeletion;

    /** The app's payment methods (D-115: no new payment type). */
    public const METHODS = ['cash', 'mobile_money', 'bank', 'card'];

    protected $table = 'platform_invoice_payments';

    protected $fillable = ['invoice_id', 'paid_on', 'amount', 'method', 'reference', 'status', 'recorded_by', 'voided_by', 'voided_at', 'void_reason'];

    protected function casts(): array
    {
        return ['method' => PaymentMethod::class, 'status' => InvoicePaymentStatus::class, 'paid_on' => 'date:Y-m-d', 'amount' => 'decimal:2', 'voided_at' => 'datetime'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PlatformInvoice::class, 'invoice_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'recorded_by');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'voided_by');
    }
}
