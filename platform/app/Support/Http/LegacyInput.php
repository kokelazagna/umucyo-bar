<?php

namespace App\Support\Http;

use App\Services\Money;

/**
 * Reads request fields like the legacy helpers (php_helper.php post_text /
 * post_int): a trimmed string, or the default when the field is missing.
 * JSON numbers are read as their text. A field sent empty arrives as null
 * (ConvertEmptyStringsToNull) and reads as '', like legacy.
 */
final class LegacyInput
{
    /** @param  array<string, mixed>  $in */
    public static function text(array $in, string $key, string $default = ''): string
    {
        $value = $in[$key] ?? null;

        return match (true) {
            is_string($value) => trim($value),
            $value === null && array_key_exists($key, $in) => '',
            is_int($value), is_float($value) => (string) $value,
            default => $default,
        };
    }

    /**
     * Legacy `is_numeric($x) && (float)$x > 0`, plus the amount must not round
     * to 0.00 (legacy would store a 0.00 movement: B6 deliberate difference M9).
     */
    public static function positiveAmount(string $value): bool
    {
        return is_numeric($value) && Money::cmp(Money::round($value, 2), '0') > 0;
    }
}
