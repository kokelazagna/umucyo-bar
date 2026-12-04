<?php

namespace App\Http\Requests\Cash;

use App\Http\Requests\Concerns\LegacyFirstError;
use App\Services\Money;
use Illuminate\Foundation\Http\FormRequest;

/** Legacy cash_controller.php `cash_open`: 0 ≤ opening ≤ 1,000,000,000. */
class OpenCashSessionRequest extends FormRequest
{
    use LegacyFirstError;

    public function authorize(): bool
    {
        return true; // role: route middleware `can:cash.operate`
    }

    protected function checks(): array
    {
        $amount = $this->text('opening_balance');
        $ok = is_numeric($amount) && Money::cmp($amount, '0') >= 0 && Money::cmp($amount, '1000000000') <= 0;

        return ['opening_balance' => $ok ? null : 'Enter the opening cash balance (0 or more).'];
    }
}
