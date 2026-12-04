<?php

namespace App\Http\Requests\Concerns;

use App\Support\Http\LegacyInput;
use Illuminate\Validation\Validator;

/**
 * For legacy forms that flash ONE message and stop (cash, debt and supplier
 * payment controllers): `checks()` returns [field => message|null] in the
 * legacy order; the first failing check is the only error reported.
 */
trait LegacyFirstError
{
    /** @return array<string, ?string> */
    abstract protected function checks(): array;

    public function rules(): array
    {
        return [];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ($this->checks() as $field => $message) {
                if ($message !== null) {
                    $validator->errors()->add($field, $message);

                    return;
                }
            }
        }];
    }

    public function text(string $key, string $default = ''): string
    {
        return LegacyInput::text($this->all(), $key, $default);
    }
}
