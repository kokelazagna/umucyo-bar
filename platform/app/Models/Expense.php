<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Models\Concerns\AppendOnly;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table `expenses`. Tenant-owned: scoped to the current organization (BelongsToOrganization). Append-only ledger: never updated or deleted.
 * Timestamps: created_at only (database default).
 */
class Expense extends BaseModel
{
    use AppendOnly, BelongsToOrganization;

    protected $table = 'expenses';

    public const UPDATED_AT = null;

    protected $fillable = [
        'expense_code',
        'expense_category_id',
        'cash_session_id',
        'description',
        'amount',
        'payment_method',
        'expense_date',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payment_method' => PaymentMethod::class,
            'expense_date' => 'date',
        ];
    }

    public function expenseCategory(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'cash_session_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
