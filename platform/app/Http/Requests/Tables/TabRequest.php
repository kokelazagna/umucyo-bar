<?php

namespace App\Http\Requests\Tables;

use App\Http\Requests\Concerns\FindsRouteRecord;
use App\Http\Requests\Concerns\LegacyFirstError;
use App\Models\OrderItem;
use App\Models\TableSession;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Table tab requests (legacy table_controller.php). The role is checked by
 * the route middleware first; then an unknown or foreign session (and draft
 * line) in the URL answers 404 before anything else (U6). The legacy
 * controller does no field validation of its own: the business checks run in
 * the actions, in the legacy order and wording.
 */
class TabRequest extends FormRequest
{
    use FindsRouteRecord, LegacyFirstError;

    public function authorize(): bool
    {
        return true; // role: route middleware `can:tables.order` / `can:tables.manage`; settle and close also check `tables.serve` (D-102)
    }

    protected function prepareForValidation(): void
    {
        $this->ensureRouteRecordExists('session', TableSession::class);
        $this->ensureRouteRecordExists('item', OrderItem::class);
    }

    protected function checks(): array
    {
        return [];
    }

    /** Legacy post_int(): (int) of the posted value, 0 when missing. */
    public function postInt(string $key): int
    {
        $value = $this->input($key);

        return is_scalar($value) ? (int) $value : 0;
    }

    public function sessionId(): int
    {
        return (int) $this->route('session');
    }
}
