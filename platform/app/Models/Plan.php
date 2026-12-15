<?php

namespace App\Models;

use App\Enums\PlanStatus;
use App\Models\Concerns\PreventsDeletion;

/**
 * Table `plans` (B13 G6, D-056): platform-wide plan records, managed only by
 * SUPER_ADMIN. Retired, never deleted. Prices (RWF, VAT not applicable) since D-115, used by billing.
 * `max_users` is enforced (active members); `max_locations` is stored for later.
 */
class Plan extends BaseModel
{
    use PreventsDeletion;

    protected $table = 'plans';

    protected $fillable = ['code', 'name', 'max_users', 'max_locations', 'price_monthly', 'price_yearly', 'status'];

    protected function casts(): array
    {
        return ['max_users' => 'integer', 'max_locations' => 'integer', 'price_monthly' => 'decimal:2', 'price_yearly' => 'decimal:2', 'status' => PlanStatus::class];
    }
}
