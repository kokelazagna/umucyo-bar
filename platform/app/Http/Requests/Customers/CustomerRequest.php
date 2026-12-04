<?php

namespace App\Http\Requests\Customers;

use App\Http\Requests\Concerns\FindsRouteRecord;
use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Legacy customer_validator.php `validate_customer` / `validate_credit_limit`
 * and customer_controller.php `customer_save`, with the legacy messages.
 *
 * credit_limit and status are read only for a manager (or owner, ability
 * `customers.credit`). For other roles they are ignored, exactly like legacy:
 * new customers get 0 / active, existing ones keep their values.
 */
class CustomerRequest extends FormRequest
{
    use FindsRouteRecord;

    public function authorize(): bool
    {
        return true; // role: route middleware `can:customers.manage`; record: CustomerPolicy
    }

    protected function prepareForValidation(): void
    {
        $this->ensureRouteRecordExists('customer', Customer::class);
    }

    public function canSetCredit(): bool
    {
        return Gate::allows('customers.credit');
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'regex:/^[0-9+\s-]{7,20}$/'],
            'address' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        $name = 'Full name is required (maximum 120 characters).';

        return [
            'full_name.required' => $name, 'full_name.string' => $name, 'full_name.max' => $name,
            'phone.*' => 'Phone number is not valid (digits, +, spaces, 7 to 20 characters).',
            'address.*' => 'Address is too long (maximum 255 characters).',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $this->canSetCredit()) {
                return;
            }
            $limit = $this->creditLimitInput();
            if (! is_numeric($limit) || (float) $limit < 0 || (float) $limit > 100000000) {
                $validator->errors()->add('credit_limit', 'Credit limit must be a number of 0 or more.');
            }
        }];
    }

    private function creditLimitInput(): string
    {
        $limit = $this->input('credit_limit');

        return $limit === null || $limit === '' ? '0' : (string) $limit;
    }

    /**
     * The values to save. $existing = [credit_limit, status] of the stored
     * customer, or null for a new one.
     *
     * @param  array{credit_limit: string, status: string}|null  $existing
     * @return array{full_name: string, phone: ?string, address: ?string, credit_limit: string, status: string}
     */
    public function customerData(?array $existing): array
    {
        $data = [
            'full_name' => (string) $this->input('full_name'),
            'phone' => $this->filled('phone') ? (string) $this->input('phone') : null,
            'address' => $this->filled('address') ? (string) $this->input('address') : null,
            'credit_limit' => $existing['credit_limit'] ?? '0',
            'status' => $existing['status'] ?? 'active',
        ];
        if ($this->canSetCredit()) {
            $data['credit_limit'] = number_format((float) $this->creditLimitInput(), 2, '.', '');
            $status = $this->input('status', 'active');
            $data['status'] = in_array($status, ['active', 'inactive', 'blocked'], true) ? $status : 'active';
        }

        return $data;
    }
}
