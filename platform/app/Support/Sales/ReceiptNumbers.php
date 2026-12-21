<?php

namespace App\Support\Sales;

use App\Models\Sale;
use App\Support\Tenancy\OrganizationScope;
use Illuminate\Database\UniqueConstraintViolationException;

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
 * the second insert (P-028 S5) and issue() goes on with the following number.
 * It does not read the highest number again: inside one transaction (an offline
 * item, a waiter's order) that read keeps answering the old one (performance F1).
 */
final class ReceiptNumbers
{
    public const PREFIX = 'REC-';

    /** More bars than can ever sell in the same instant; after that the caller refuses the sale. */
    private const TRIES = 100;

    /**
     * Inserts one sale under the next free number. A refused insert waits for the sale that holds the number and
     * undoes only itself, so the locks and the work of the transaction stay.
     *
     * @param  callable(string): Sale  $insert
     */
    public static function issue(callable $insert): Sale
    {
        $number = self::next();
        for ($try = 1; ; $try++) {
            try {
                return $insert($number);
            } catch (UniqueConstraintViolationException $e) {
                if (! self::isTaken($e) || $try >= self::TRIES) {
                    throw $e;
                }
                $number = self::format((int) substr($number, 13) + 1);
            }
        }
    }

    public static function isTaken(UniqueConstraintViolationException $e): bool
    {
        return preg_match("/for key '(receipt_no|uq_sales_receipt_org)'/", $e->getMessage()) === 1;
    }

    private static function format(int $number): string
    {
        return self::PREFIX.now()->format('Ymd').'-'.str_pad((string) max(1, $number), 4, '0', STR_PAD_LEFT);
    }

    public static function next(): string
    {
        $prefix = self::PREFIX.now()->format('Ymd').'-';
        $next = (int) Sale::query()
            ->withoutGlobalScope(OrganizationScope::class)
            ->where('receipt_no', 'like', $prefix.'%')
            ->selectRaw('COALESCE(MAX(CAST(SUBSTRING(receipt_no, 14) AS UNSIGNED)), 0) + 1 AS next_no')
            ->value('next_no');

        return self::format($next);
    }
}
