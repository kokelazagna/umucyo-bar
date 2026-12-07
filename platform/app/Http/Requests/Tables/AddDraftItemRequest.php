<?php

namespace App\Http\Requests\Tables;

use App\Support\Tables\TabKeys;

/**
 * Legacy table_add (:181-199): product, unit and quantity. The optional
 * idempotency key (P-033) must be well formed when it is sent.
 */
class AddDraftItemRequest extends TabRequest
{
    protected function checks(): array
    {
        $key = $this->text('client_id');

        return ['client_id' => $key === '' || preg_match(TabKeys::FORMAT, $key) === 1 ? null : TabKeys::INVALID];
    }

    public function clientId(): ?string
    {
        $key = $this->text('client_id');

        return $key === '' ? null : $key;
    }
}
