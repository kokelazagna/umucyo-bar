<?php

namespace App\Http\Requests\Sales;

use App\Http\Requests\Concerns\FindsRouteRecord;
use App\Http\Requests\Concerns\LegacyFirstError;
use App\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Legacy sale_controller.php `sale_cancel` (:66-82): the reason is checked by
 * supplier_validator.php validate_cancel_reason (3 to 255 characters). An
 * unknown or foreign sale is a 404 before validation.
 */
class CancelSaleRequest extends FormRequest
{
    use FindsRouteRecord, LegacyFirstError;

    public function authorize(): bool
    {
        return true; // role: route middleware `can:sales.cancel`; record: SalePolicy
    }

    protected function prepareForValidation(): void
    {
        $this->ensureRouteRecordExists('sale', Sale::class);
    }

    protected function checks(): array
    {
        $reason = $this->text('reason');

        return ['reason' => mb_strlen($reason) >= 3 && mb_strlen($reason) <= 255 ? null : 'Enter a reason for cancelling (3 to 255 characters).'];
    }
}
