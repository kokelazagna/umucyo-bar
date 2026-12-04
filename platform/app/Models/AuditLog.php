<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table `audit_logs`. Tenant-owned: scoped to the current organization (BelongsToOrganization). Append-only ledger: never updated or deleted. Platform events (login_failed) keep organization_id NULL.
 * Timestamps: created_at only (database default).
 */
class AuditLog extends BaseModel
{
    use AppendOnly, BelongsToOrganization;

    protected $table = 'audit_logs';

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'action',
        'entity_type',
        'entity_id',
        'details',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'entity_id' => 'integer',
        ];
    }

    public function allowsPlatformRows(): bool
    {
        return true;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
