<?php

namespace App\Reports;

use App\Services\Money;

/**
 * The running totals of one pass over a report's rows (B9 §6.4): the row
 * count and exact sums of the listed keys. Totals and summaries are always
 * computed from ALL rows, never from a page (legacy sum_report_rows()).
 * An empty string (a cell legacy leaves blank, e.g. the variance of an open
 * cash session) adds nothing.
 *
 * Exactness: 2-decimal values and integers are added as integer cents (exact,
 * and fast on large reports, P-041); any other value goes through Money
 * (bcmath). sum() joins both parts exactly.
 */
final class Tally
{
    public int $count = 0;

    /** @var array<string, int> */
    private array $cents;

    /** @var array<string, string> */
    private array $other;

    /** @param list<string> $keys */
    public function __construct(array $keys)
    {
        $this->cents = array_fill_keys($keys, 0);
        $this->other = array_fill_keys($keys, '0');
    }

    /** @param array<string, string> $sums  exact totals computed elsewhere (KeysetReport::aggregate) */
    public static function fromTotals(int $count, array $sums): self
    {
        $tally = new self(array_keys($sums));
        $tally->count = $count;
        foreach ($sums as $key => $sum) {
            $tally->other[$key] = $sum;
        }

        return $tally;
    }

    /** @param array<string, mixed> $row */
    public function add(array $row): void
    {
        $this->count++;
        foreach ($this->cents as $key => $_) {
            $value = $row[$key] ?? '';
            if ($value === '' || $value === null) {
                continue;
            }
            if (is_int($value)) {
                $this->cents[$key] += $value * 100;
            } elseif (is_string($value) && preg_match(Values::CENTS, $value) === 1) {
                $this->cents[$key] += (int) str_replace('.', '', $value);
            } else {
                $this->other[$key] = Money::add($this->other[$key], Values::num($value));
            }
        }
    }

    /** Exact sum (decimal string). */
    public function sum(string $key): string
    {
        $cents = $this->cents[$key];
        $sign = $cents < 0 ? '-' : '';
        $digits = str_pad((string) abs($cents), 3, '0', STR_PAD_LEFT);

        return Money::add($sign.substr($digits, 0, -2).'.'.substr($digits, -2), $this->other[$key]);
    }

    public function money(string $key): string
    {
        return Values::money($this->sum($key));
    }

    public function int(string $key): int
    {
        return Values::int($this->sum($key));
    }
}
