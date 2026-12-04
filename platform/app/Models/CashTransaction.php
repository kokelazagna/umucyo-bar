<?php

namespace App\Models;

use App\Enums\CashDirection;
use App\Enums\CashTransactionType;
use App\Models\Concerns\AppendOnly;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table `cash_transactions`. Tenant-owned: scoped to the current organization (BelongsToOrganization). Append-only ledger: never updated or deleted.
 * Timestamps: created_at only (database default).
 */
class CashTransaction extends BaseModel
{
    use AppendOnly, BelongsToOrganization;

    protected $table = 'cash_transactions';

    public const UPDATED_AT = null;

    protected $fillable = [
        'cash_session_id',
        'txn_type',
        'direction',
        'amount',
        'reference_type',
        'reference_id',
        'description',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'txn_type' => CashTransactionType::class,
            'direction' => CashDirection::class,
            'amount' => 'decimal:2',
            'reference_id' => 'integer',
        ];
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'cash_session_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
