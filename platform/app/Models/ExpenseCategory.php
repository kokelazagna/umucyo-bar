<?php

namespace App\Models;

use App\Enums\ActiveStatus;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table `expense_categories`. Tenant-owned: scoped to the current organization (BelongsToOrganization).
 * Timestamps: created_at only (database default).
 */
class ExpenseCategory extends BaseModel
{
    use BelongsToOrganization;

    protected $table = 'expense_categories';

    public const UPDATED_AT = null;

    protected $fillable = [
        'name',
        'description',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => ActiveStatus::class,
        ];
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'expense_category_id');
    }
}
