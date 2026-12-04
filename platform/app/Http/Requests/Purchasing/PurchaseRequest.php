<?php

namespace App\Http\Requests\Purchasing;

use App\Support\Purchasing\PurchaseInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Legacy purchase_controller.php `purchase_store`: the whole form is read and
 * checked by PurchaseInput (legacy purchase_collect_input, every message
 * collected, legacy wording).
 */
class PurchaseRequest extends FormRequest
{
    private ?PurchaseInput $purchase = null;

    public function authorize(): bool
    {
        return true; // role: route middleware `can:purchases.manage`
    }

    public function rules(): array
    {
        return [];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ($this->purchaseInput()->errors as $key => $messages) {
                foreach ($messages as $message) {
                    $validator->errors()->add($key, $message);
                }
            }
        }];
    }

    public function purchaseInput(): PurchaseInput
    {
        return $this->purchase ??= app(PurchaseInput::class)->collect($this->all());
    }
}
