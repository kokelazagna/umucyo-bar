<?php

namespace App\Http\Requests\Purchasing;

use App\Http\Requests\Concerns\FindsRouteRecord;
use App\Models\Purchase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Legacy purchase_cancel + supplier_validator.php `validate_cancel_reason` (trimmed, 3–255 characters). */
class CancelPurchaseRequest extends FormRequest
{
    use FindsRouteRecord;

    public function authorize(): bool
    {
        return true; // role: route middleware `can:purchases.manage`; record: PurchasePolicy
    }

    protected function prepareForValidation(): void
    {
        $this->ensureRouteRecordExists('purchase', Purchase::class);
    }

    public function rules(): array
    {
        return [];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $length = mb_strlen($this->reason());
            if ($length < 3 || $length > 255) {
                $validator->errors()->add('reason', 'Enter a reason for cancelling (3 to 255 characters).');
            }
        }];
    }

    public function reason(): string
    {
        $value = $this->input('reason');

        return is_string($value) ? trim($value) : '';
    }
}
