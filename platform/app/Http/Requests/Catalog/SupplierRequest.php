<?php

namespace App\Http\Requests\Catalog;

use App\Http\Requests\Concerns\FindsRouteRecord;
use App\Models\Supplier;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Legacy supplier_validator.php `validate_supplier`, with the legacy messages.
 * Status: an unknown value becomes 'active' (the validator's intent; legacy
 * itself stored an empty enum value, B4 report §3).
 */
class SupplierRequest extends FormRequest
{
    use FindsRouteRecord;

    private const PHONE = 'Phone number is not valid (digits, +, spaces, 7 to 20 characters).';

    public function authorize(): bool
    {
        return true; // role: route middleware `can:catalog.manage`; record: SupplierPolicy
    }

    protected function prepareForValidation(): void
    {
        $this->ensureRouteRecordExists('supplier', Supplier::class);
        $status = $this->input('status');
        $this->merge(['status' => in_array($status, ['active', 'inactive'], true) ? $status : 'active']);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'business_name' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'regex:/^[0-9+\s-]{7,20}$/'],
            'email' => ['nullable', 'string', 'max:120', 'email:filter'],
            'address' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'in:active,inactive'],
        ];
    }

    public function messages(): array
    {
        $name = 'Supplier name is required (maximum 120 characters).';
        $email = 'Email address is not valid.';

        return [
            'name.required' => $name, 'name.string' => $name, 'name.max' => $name,
            'business_name.*' => 'Business name is too long (maximum 150 characters).',
            'phone.*' => self::PHONE,
            'email.*' => $email,
            'address.*' => 'Address is too long (maximum 255 characters).',
        ];
    }

    /** @return array<string, ?string> */
    public function supplierData(): array
    {
        $data = ['name' => (string) $this->input('name'), 'status' => (string) $this->input('status')];
        foreach (['business_name', 'phone', 'email', 'address'] as $field) {
            $value = $this->input($field);
            $data[$field] = $value === null || $value === '' ? null : (string) $value; // '' saved as NULL
        }

        return $data;
    }
}
