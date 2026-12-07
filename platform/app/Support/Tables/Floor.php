<?php

namespace App\Support\Tables;

use App\Models\BarTable;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\TableSession;
use App\Services\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Shared floor queries for the B8 table actions (legacy table_model.php).
 *
 * bar_tables has no organization_id: a table belongs to the current
 * organization through its area (whereHas('area') applies the tenant scope
 * of BarArea), like legacy find_table() / set_table_status().
 */
final class Floor
{
    public const NOT_OPEN = 'This table session is not open.';

    /** Legacy find_table (+ U2: locked when $lock). */
    public static function table(int $id, bool $lock = false): ?BarTable
    {
        $query = BarTable::query()->whereKey($id)->whereHas('area');

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    /** Legacy set_table_status (only a table of the current organization). */
    public static function setTableStatus(int $tableId, string $status): void
    {
        BarTable::query()->whereKey($tableId)->whereHas('area')->update(['status' => $status]);
    }

    public static function tableCode(int $tableId): ?string
    {
        return BarTable::query()->whereKey($tableId)->whereHas('area')->value('code');
    }

    /** Legacy find_table_session_row / find_session_with_table: the session, locked. */
    public static function lockSession(int $id): ?TableSession
    {
        return TableSession::query()->whereKey($id)->lockForUpdate()->first();
    }

    /** The session must exist (else 404 was answered earlier) and be open. */
    public static function lockOpenSession(int $id, string $field = 'session'): TableSession
    {
        $session = self::lockSession($id);
        if ($session === null || $session->getRawOriginal('status') !== 'open') {
            throw ValidationException::withMessages([$field => self::NOT_OPEN]);
        }

        return $session;
    }

    /** Legacy find_open_sale_of_session_locked: the tab. */
    public static function lockOpenSale(int $sessionId): ?Sale
    {
        return Sale::query()->where('table_session_id', $sessionId)->where('status', 'open')->lockForUpdate()->first();
    }

    /** Legacy sum_active_sale_items. */
    public static function activeSubtotal(int $saleId): string
    {
        $sum = '0';
        foreach (SaleItem::query()->where('sale_id', $saleId)->where('line_status', 'active')->pluck('subtotal') as $value) {
            $sum = Money::add($sum, (string) $value);
        }

        return Money::round($sum, 2);
    }

    public static function activeLineCount(int $saleId): int
    {
        return SaleItem::query()->where('sale_id', $saleId)->where('line_status', 'active')->count();
    }

    /** Legacy sum_payments. */
    public static function paymentsTotal(int $saleId): string
    {
        $sum = '0';
        foreach (Payment::query()->where('sale_id', $saleId)->pluck('amount') as $value) {
            $sum = Money::add($sum, (string) $value);
        }

        return Money::round($sum, 2);
    }

    /** Legacy count_draft_items: unserved lines of the session's draft rounds. */
    public static function draftLineCount(int $sessionId): int
    {
        return (int) DB::table('order_items as oi')->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->where('o.table_session_id', $sessionId)->where('o.state', 'draft')->where('oi.state', 'draft')
            ->where('o.organization_id', self::organization())->count();
    }

    /** Legacy count_served_items. */
    public static function servedLineCount(int $sessionId): int
    {
        return (int) DB::table('order_items as oi')->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->where('o.table_session_id', $sessionId)->where('oi.state', 'served')
            ->where('o.organization_id', self::organization())->count();
    }

    private static function organization(): int
    {
        return TenantContext::current()->require();
    }
}
