<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Legacy settings_controller.php `settings_unit_update` + settings_validator.php
 * `validate_unit_price`. The factor range and the base/extra unit rules are
 * checked by UpdateUnitConversion (legacy settings_service.php:16).
 */
class UnitConversionRequest extends FormRequest
{
    private const FACTOR = 'The conversion factor must be a whole number from 1 to 1000.';

    public function authorize(): bool
    {
        return true; // role: route middleware `can:settings.manage`; record: ProductUnitPolicy
    }

    public function rules(): array
    {
        return [
            'factor' => ['required', 'integer', 'between:1,1000'],
            'price' => ['required', 'numeric'],
            'reason' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'factor.*' => self::FACTOR,
            'price.*' => 'Enter a valid price.',
        ];
    }

    public function reason(): ?string
    {
        $reason = $this->input('reason');

        return $reason ?: null; // legacy: $reason ?: null
    }
}
