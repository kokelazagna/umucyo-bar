<?php

namespace App\Http\Requests\Cash;

use App\Http\Requests\Concerns\FindsRouteRecord;
use App\Http\Requests\Concerns\LegacyFirstError;
use App\Models\CashSession;
use App\Services\Money;
use Illuminate\Foundation\Http\FormRequest;

/** Legacy cash_controller.php `cash_close`: counted ≥ 0, note ≤ 255 characters. */
class CloseCashSessionRequest extends FormRequest
{
    use FindsRouteRecord, LegacyFirstError;

    public function authorize(): bool
    {
        return true; // role: route middleware `can:cash.operate`; record: CashSessionPolicy
    }

    protected function prepareForValidation(): void
    {
        $this->ensureRouteRecordExists('session', CashSession::class);
    }

    protected function checks(): array
    {
        $counted = $this->text('counted');

        return [
            'counted' => is_numeric($counted) && Money::cmp($counted, '0') >= 0 ? null : 'Enter the cash you counted in the drawer.',
            'notes' => mb_strlen($this->text('notes')) > 255 ? 'The note is too long (maximum 255 characters).' : null,
        ];
    }

    public function notes(): ?string
    {
        $notes = $this->text('notes');

        return $notes !== '' ? $notes : null;
    }
}
