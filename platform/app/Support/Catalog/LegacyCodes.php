<?php

namespace App\Support\Catalog;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Supplier;
use App\Support\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Record codes exactly like the legacy generators (PRD-0001, SUP-0001, CUS-0001):
 * product_model.php `next_product_code`, supplier_model.php `next_supplier_code`,
 * customer_model.php `next_customer_code`.
 *
 * The sequence is deliberately GLOBAL (across organizations): product_code,
 * supplier_code and customer_code still carry global UNIQUE keys until
 * migration 004, and both apps must keep issuing codes from the same sequence
 * while they share the database. Only the highest number is read from other
 * organizations, never their rows.
 *
 * Known legacy race (kept): two simultaneous creates can compute the same code;
 * the UNIQUE key then rejects the second insert, so no duplicate is stored.
 */
final class LegacyCodes
{
    public static function nextProductCode(): string
    {
        return self::next(Product::class, 'product_code', 'PRD-');
    }

    public static function nextSupplierCode(): string
    {
        return self::next(Supplier::class, 'supplier_code', 'SUP-');
    }

    public static function nextCustomerCode(): string
    {
        return self::next(Customer::class, 'customer_code', 'CUS-');
    }

    /** @param  class-string<Model>  $model */
    /** expense_model.php `next_expense_code` (EXP-0001…, global like the others; B6). */
    public static function nextExpenseCode(): string
    {
        return self::next(Expense::class, 'expense_code', 'EXP-');
    }

    /**
     * Inserts one expense under the next free code. When another bar took that code a moment before, the insert
     * goes on with the following one, like ReceiptNumbers::issue(): inside one transaction (an offline item) the
     * highest code is read from an old picture, so reading it again would not help (performance P5).
     *
     * @param  callable(string): Expense  $insert
     */
    public static function issueExpense(callable $insert): Expense
    {
        $code = self::nextExpenseCode();
        for ($try = 1; ; $try++) {
            try {
                return $insert($code);
            } catch (UniqueConstraintViolationException $e) {
                if (! str_contains($e->getMessage(), "for key 'expense_code'") || $try >= 100) {
                    throw $e;
                }
                $code = 'EXP-'.str_pad((string) ((int) substr($code, 4) + 1), 4, '0', STR_PAD_LEFT);
            }
        }
    }

    private static function next(string $model, string $column, string $prefix): string
    {
        $next = (int) $model::query()
            ->withoutGlobalScope(OrganizationScope::class)
            ->where($column, 'like', $prefix.'%')
            ->selectRaw("COALESCE(MAX(CAST(SUBSTRING({$column}, 5) AS UNSIGNED)), 0) + 1 AS next_no")
            ->value('next_no');

        return $prefix.str_pad((string) max(1, $next), 4, '0', STR_PAD_LEFT);
    }
}
