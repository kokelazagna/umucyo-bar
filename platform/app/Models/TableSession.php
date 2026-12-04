<?php

namespace App\Models;

use App\Enums\SessionStatus;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table `table_sessions`. Tenant-owned: scoped to the current organization (BelongsToOrganization).
 * Timestamps: no Eloquent timestamps (the table has its own date columns).
 */
class TableSession extends BaseModel
{
    use BelongsToOrganization;

    protected $table = 'table_sessions';

    public $timestamps = false;

    protected $fillable = [
        'table_id',
        'opened_at',
        'opened_by',
        'assigned_waiter_id',
        'status',
        'closed_at',
        'closed_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'status' => SessionStatus::class,
        ];
    }

    public function barTable(): BelongsTo
    {
        return $this->belongsTo(BarTable::class, 'table_id');
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function assignedWaiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_waiter_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'table_session_id');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'table_session_id');
    }
}
