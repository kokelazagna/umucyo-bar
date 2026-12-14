<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table `waiter_assignments` (D-105): a waiter given an area (all its tables) or one table.
 * Tenant-owned: scoped to the current organization (BelongsToOrganization). Written only by
 * WaiterAssignmentController; rows are removed when the manager takes the waiter off (not a
 * financial record). Timestamps: created_at only (database default).
 */
class WaiterAssignment extends BaseModel
{
    use BelongsToOrganization;

    protected $table = 'waiter_assignments';

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'area_id', 'table_id', 'assigned_by'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(BarArea::class, 'area_id');
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(BarTable::class, 'table_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
