<?php

namespace App\Http\Requests\Cash;

use App\Http\Requests\Concerns\FindsRouteRecord;
use App\Http\Requests\Concerns\LegacyFirstError;
use App\Models\CashSession;
use App\Support\Http\LegacyInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Legacy cash_controller.php `cash_deposit` / `cash_withdraw` (manager):
 * amount > 0; a deposit description defaults to "Cash deposit" (cut to 255);
 * a withdrawal needs a reason of 3–255 characters (settings_validator.php
 * validate_withdrawal_reason).
 */
class CashMovementRequest extends FormRequest
{
    use FindsRouteRecord, LegacyFirstError;

    public function authorize(): bool
    {
        return true; // role: route middleware `can:cash.deposit_withdraw`; record: CashSessionPolicy
    }

    protected function prepareForValidation(): void
    {
        $this->ensureRouteRecordExists('session', CashSession::class);
    }

    private function isWithdrawal(): bool
    {
        return $this->routeIs('cash.withdraw');
    }

    protected function checks(): array
    {
        $withdrawal = $this->isWithdrawal();
        $reason = $this->text('description');

        return [
            'amount' => LegacyInput::positiveAmount($this->text('amount')) ? null
                : ($withdrawal ? 'Enter a withdrawal amount greater than 0.' : 'Enter a deposit amount greater than 0.'),
            'description' => $withdrawal && (mb_strlen($reason) < 3 || mb_strlen($reason) > 255)
                ? 'Enter a reason for the withdrawal (3 to 255 characters).' : null,
        ];
    }

    public function amount(): string
    {
        return $this->text('amount');
    }

    public function description(): string
    {
        $desc = $this->text('description');

        return $this->isWithdrawal() ? $desc : ($desc !== '' ? mb_substr($desc, 0, 255) : 'Cash deposit');
    }
}
