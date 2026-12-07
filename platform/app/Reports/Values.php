<?php

namespace App\Reports;

use App\Services\Money;

/**
 * Report cell values (B9 V1, P-039): money as exact strings with 2 decimals,
 * percentages rounded to 1 decimal (legacy percent_of), integers as ints.
 */
final class Values
{
    /** A plain 2-decimal string (what a DECIMAL(…,2) column returns). */
    public const CENTS = '/^-?\d{1,15}\.\d{2}$/';

    public static function money(mixed $value): string
    {
        if (is_string($value) && preg_match(self::CENTS, $value) === 1 && $value !== '-0.00') {
            return $value; // already exact with 2 decimals: no arithmetic needed (B9 benchmark, P-041)
        }

        return Money::round(self::num($value), 2);
    }

    public static function int(mixed $value): int
    {
        if (is_int($value) || (is_string($value) && preg_match('/^-?\d{1,18}$/', $value) === 1)) {
            return (int) $value;
        }

        return (int) Money::round(self::num($value), 0);
    }

    /** Legacy percent_of(): round(part / whole * 100, 1), 0 when whole is not above 0. */
    public static function pct(string $part, string $whole): float
    {
        if (Money::cmp($whole, '0') <= 0) {
            return 0.0;
        }

        return (float) Money::round(Money::div(Money::mul($part, '100'), $whole), 1);
    }

    /** A database number (string, int, float or null) as a decimal string. */
    public static function num(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '0';
        }
        if (is_float($value)) {
            return Money::of(rtrim(rtrim(sprintf('%.10F', $value), '0'), '.'));
        }

        return Money::of((string) $value);
    }
}
