<?php

namespace App\Models;

use App\Enums\OrderState;
use App\Enums\SalesChannel;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table `orders`. Tenant-owned: scoped to the current organization (BelongsToOrganization).
 * Timestamps: created_at only (database default).
 */
class Order extends BaseModel
{
    use BelongsToOrganization;

    protected $table = 'orders';

    public const UPDATED_AT = null;

    protected $fillable = [
        'table_session_id',
        'sales_channel',
        'created_by',
        'state',
    ];

    protected function casts(): array
    {
        return [
            'sales_channel' => SalesChannel::class,
            'state' => OrderState::class,
        ];
    }

    public function tableSession(): BelongsTo
    {
        return $this->belongsTo(TableSession::class, 'table_session_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }
}
