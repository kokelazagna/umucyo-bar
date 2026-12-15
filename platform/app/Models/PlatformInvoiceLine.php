<?php

namespace App\Models;

use App\Enums\InvoiceLineKind;
use App\Models\Concerns\PreventsDeletion;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `platform_invoice_lines` (D-115): a plan period or the set-up fee. Written once with its invoice. */
class PlatformInvoiceLine extends BaseModel
{
    use PreventsDeletion;

    public const UPDATED_AT = null;

    protected $table = 'platform_invoice_lines';

    protected $fillable = ['invoice_id', 'kind', 'description', 'quantity', 'unit_price', 'amount'];

    protected function casts(): array
    {
        return ['kind' => InvoiceLineKind::class, 'quantity' => 'integer', 'unit_price' => 'decimal:2', 'amount' => 'decimal:2'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PlatformInvoice::class, 'invoice_id');
    }
}
