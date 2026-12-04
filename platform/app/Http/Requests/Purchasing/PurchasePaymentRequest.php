<?php

namespace App\Http\Requests\Purchasing;

use App\Http\Requests\Concerns\FindsRouteRecord;
use App\Http\Requests\Concerns\LegacyFirstError;
use App\Models\Purchase;
use App\Services\Money;
use App\Support\Purchasing\PurchaseInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Legacy purchase_controller.php `purchase_pay`: supplier_validator.php
 * validate_payment_amount, then the method (cash, mobile money, bank).
 */
class PurchasePaymentRequest extends FormRequest
{
    use FindsRouteRecord, LegacyFirstError;

    public function authorize(): bool
    {
        return true; // role: route middleware `can:purchases.manage`; record: PurchasePolicy
    }

    protected function prepareForValidation(): void
    {
        $this->ensureRouteRecordExists('purchase', Purchase::class);
    }

    protected function checks(): array
    {
        $amount = $this->text('amount');

        return [
            'amount' => is_numeric($amount) && Money::cmp($amount, '0') > 0 ? null : 'Enter a payment amount greater than 0.',
            'payment_method' => in_array($this->text('payment_method'), PurchaseInput::PAYMENT_METHODS, true) ? null : 'Choose a payment method.',
        ];
    }
}
