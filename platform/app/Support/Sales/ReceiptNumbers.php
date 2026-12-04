<?php

namespace App\Support\Sales;

use App\Models\Sale;
use App\Support\Tenancy\OrganizationScope;

/**
 * Receipt numbers exactly like legacy sale_model.php `next_receipt_number`:
 * REC-YYYYMMDD-NNNN, the counter restarts every day (Africa/Kigali date).
 *
 * The sequence is deliberately GLOBAL (across organizations): sales.receipt_no
 * still has a global UNIQUE key next to uq_sales_receipt_org until migration
 * 004, and both apps issue numbers from the same sequence while they share the
 * database. Only the highest number is read from other organizations.
 *
 * Two simultaneous sales can compute the same number: the UNIQUE key rejects
 * the second insert and CreateSale retries (P-028 S5; the legacy retry never
 * runs, finding F2).
 */
final class ReceiptNumbers
{
    public const PREFIX = 'REC-';

    public static function next(): string
    {
        $prefix = self::PREFIX.now()->format('Ymd').'-';
        $next = (int) Sale::query()
            ->withoutGlobalScope(OrganizationScope::class)
            ->where('receipt_no', 'like', $prefix.'%')
            ->selectRaw('COALESCE(MAX(CAST(SUBSTRING(receipt_no, 14) AS UNSIGNED)), 0) + 1 AS next_no')
            ->value('next_no');

        return $prefix.str_pad((string) max(1, $next), 4, '0', STR_PAD_LEFT);
    }
}
