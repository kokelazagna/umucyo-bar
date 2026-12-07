<?php

namespace App\Models;

use App\Enums\PlanStatus;
use App\Models\Concerns\PreventsDeletion;

/**
 * Table `plans` (B13 G6, D-056): platform-wide plan records, managed only by
 * SUPER_ADMIN. Limits only: no prices and no billing. Retired, never deleted.
 * `max_users` is enforced (active members); `max_locations` is stored for later.
 */
class Plan extends BaseModel
{
    use PreventsDeletion;

    protected $table = 'plans';

    protected $fillable = ['code', 'name', 'max_users', 'max_locations', 'status'];

    protected function casts(): array
    {
        return ['max_users' => 'integer', 'max_locations' => 'integer', 'status' => PlanStatus::class];
    }
}
