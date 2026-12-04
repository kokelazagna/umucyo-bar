<?php

namespace App\Http\Requests\Debts;

use App\Http\Requests\Concerns\FindsRouteRecord;
use App\Http\Requests\Concerns\LegacyFirstError;
use App\Models\Customer;
use App\Services\Money;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Legacy debt_controller.php `debt_pay`: customer_validator.php
 * validate_debt_payment (amount only; the method is checked by the service);
 * reference cut to 60 characters and the note to 255, like legacy.
 */
class DebtPaymentRequest extends FormRequest
{
    use FindsRouteRecord, LegacyFirstError;

    public function authorize(): bool
    {
        return true; // role: route middleware `can:debts.pay`; record: CustomerPolicy
    }

    protected function prepareForValidation(): void
    {
        $this->ensureRouteRecordExists('customer', Customer::class);
    }

    protected function checks(): array
    {
        $amount = $this->text('amount');

        return ['amount' => is_numeric($amount) && Money::cmp($amount, '0') > 0 ? null : 'Enter a payment amount greater than 0.'];
    }

    public function reference(): string
    {
        return mb_substr($this->text('reference'), 0, 60);
    }

    public function notes(): string
    {
        return mb_substr($this->text('notes'), 0, 255);
    }
}
