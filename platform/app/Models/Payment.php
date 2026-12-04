<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Models\Concerns\PreventsDeletion;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table `payments`. No organization_id: reached through its scoped parent; Policies check the parent. Financial record: never deleted (cancelled instead).
 * Timestamps: no Eloquent timestamps (the table has its own date columns).
 */
class Payment extends BaseModel
{
    use PreventsDeletion;

    protected $table = 'payments';

    public $timestamps = false;

    protected $fillable = [
        'sale_id',
        'method',
        'amount',
        'reference',
        'received_by',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
