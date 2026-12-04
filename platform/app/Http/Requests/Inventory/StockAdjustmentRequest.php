<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Legacy stock_controller.php `stock_store` + stock_validator.php
 * `validate_stock_adjustment` (format checks, legacy messages). The type,
 * direction, reason and stock rules are checked by AdjustStock, in the
 * legacy order (stock_service.php apply_stock_adjustment).
 */
class StockAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role: route middleware `can:stock.manage`
    }

    public function rules(): array
    {
        return [];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $d = $this->adjustment();
            if (! ctype_digit($d['quantity']) || (int) $d['quantity'] < 1) {
                $validator->errors()->add('quantity', 'Quantity must be a whole number of 1 or more.');
            }
            if ($d['product_id'] <= 0) {
                $validator->errors()->add('product_id', 'Choose a product.');
            }
        }];
    }

    /** @return array{product_id: int, unit_id: int, quantity: string, type: string, direction: string, reason: string} */
    public function adjustment(): array
    {
        return [
            'product_id' => (int) $this->text('product_id', '0'),
            'unit_id' => (int) $this->text('unit_id', '0'),
            'quantity' => $this->text('quantity'),
            'type' => $this->text('type'),
            'direction' => $this->text('direction', 'decrease'),
            'reason' => $this->text('reason'),
        ];
    }

    /** legacy post_text() / post_int(); JSON numbers are read as their text; a field sent empty (null after ConvertEmptyStringsToNull) reads as '' */
    private function text(string $key, string $default = ''): string
    {
        $value = $this->input($key);

        return match (true) {
            is_string($value) => trim($value),
            $value === null && array_key_exists($key, $this->all()) => '',
            is_int($value), is_float($value) => (string) $value,
            default => $default,
        };
    }
}
