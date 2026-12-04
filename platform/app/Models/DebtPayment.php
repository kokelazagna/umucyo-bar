<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Models\Concerns\AppendOnly;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table `debt_payments`. Tenant-owned: scoped to the current organization (BelongsToOrganization). Append-only ledger: never updated or deleted.
 * Timestamps: no Eloquent timestamps (the table has its own date columns).
 */
class DebtPayment extends BaseModel
{
    use AppendOnly, BelongsToOrganization;

    protected $table = 'debt_payments';

    public $timestamps = false;

    protected $fillable = [
        'customer_id',
        'customer_debt_id',
        'cash_session_id',
        'amount',
        'method',
        'reference',
        'received_by',
        'paid_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'method' => PaymentMethod::class,
            'paid_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function customerDebt(): BelongsTo
    {
        return $this->belongsTo(CustomerDebt::class, 'customer_debt_id');
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'cash_session_id');
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
