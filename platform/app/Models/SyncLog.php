<?php

namespace App\Models;

use App\Enums\SyncStatus;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table `sync_log`. Tenant-owned: scoped to the current organization (BelongsToOrganization).
 * Timestamps: no Eloquent timestamps (the table has its own date columns).
 */
class SyncLog extends BaseModel
{
    use BelongsToOrganization;

    protected $table = 'sync_log';

    public $timestamps = false;

    protected $fillable = [
        'client_id',
        'user_id',
        'action_type',
        'payload',
        'status',
        'message',
        'result_ref_type',
        'result_ref_id',
        'client_created_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => SyncStatus::class,
            'result_ref_id' => 'integer',
            'client_created_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
