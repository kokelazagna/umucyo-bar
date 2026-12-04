<?php

namespace App\Models;

use App\Enums\SessionStatus;
use App\Models\Concerns\PreventsDeletion;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table `cash_sessions`. Tenant-owned: scoped to the current organization (BelongsToOrganization). Financial record: never deleted (cancelled instead).
 * Timestamps: no Eloquent timestamps (the table has its own date columns).
 */
class CashSession extends BaseModel
{
    use BelongsToOrganization, PreventsDeletion;

    protected $table = 'cash_sessions';

    public $timestamps = false;

    protected $fillable = [
        'opened_by',
        'closed_by',
        'opened_at',
        'closed_at',
        'opening_balance',
        'expected_closing',
        'counted_closing',
        'variance',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_balance' => 'decimal:2',
            'expected_closing' => 'decimal:2',
            'counted_closing' => 'decimal:2',
            'variance' => 'decimal:2',
            'status' => SessionStatus::class,
        ];
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(CashTransaction::class, 'cash_session_id');
    }
}
