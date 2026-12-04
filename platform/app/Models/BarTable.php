<?php

namespace App\Models;

use App\Enums\BarTableStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table `bar_tables`. No organization_id: reached through its scoped parent; Policies check the parent.
 * Timestamps: created_at only (database default).
 */
class BarTable extends BaseModel
{
    protected $table = 'bar_tables';

    public const UPDATED_AT = null;

    protected $fillable = [
        'code',
        'area_id',
        'capacity',
        'status',
        'active',
        'floor_position',
    ];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'status' => BarTableStatus::class,
            'active' => 'boolean',
        ];
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(BarArea::class, 'area_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(TableSession::class, 'table_id');
    }
}
