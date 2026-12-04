<?php

namespace App\Support\Cash;

/**
 * The totals of one cash session (legacy cash_service.php get_cash_summary),
 * as exact decimal strings with 2 decimals.
 *
 * expected = round(opening + (sale + debt_payment + deposit)
 *                  − (supplier_payment + expense + owner_withdrawal + refund), 2)
 */
final class CashSummary
{
    /** @param  array<string, string>  $byType  txn_type => total */
    public function __construct(
        public readonly string $opening,
        public readonly array $byType,
        public readonly string $totalIn,
        public readonly string $totalOut,
        public readonly string $expected,
    ) {}

    /** @return array<string, string> the legacy array shape (per-type totals, opening, total_in, total_out, expected) */
    public function toArray(): array
    {
        return $this->byType + [
            'opening' => $this->opening,
            'total_in' => $this->totalIn,
            'total_out' => $this->totalOut,
            'expected' => $this->expected,
        ];
    }
}
