<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Exact decimal arithmetic on strings (bcmath), so money, costs and the
 * weighted-average cost never pass through a float. Rounding is half away
 * from zero, the rule of PHP round() and number_format() that the legacy
 * app uses, so results equal legacy to the last stored digit.
 */
final class Money
{
    /** Internal precision of divisions before the final rounding. */
    private const WORK = 20;

    /** A numeric input (`is_numeric`) as a plain decimal string: "1e3" → "1000", "+5" → "5", ".5" → "0.5". */
    public static function of(string|int $value): string
    {
        $value = trim((string) $value);
        if (preg_match('/^([+-]?)(\d*)(?:\.(\d*))?$/', $value, $m) && ($m[2] !== '' || ($m[3] ?? '') !== '')) {
            $int = ltrim($m[2], '0') ?: '0';
            $frac = rtrim($m[3] ?? '', '0');
            $out = $int.($frac !== '' ? '.'.$frac : '');

            return ($m[1] === '-' && $out !== '0') ? '-'.$out : $out;
        }
        if (! is_numeric($value)) {
            throw new InvalidArgumentException("Not a number: {$value}");
        }

        // Exponent notation: legacy reads it through (float); keep 10 decimals of it.
        return self::of(rtrim(rtrim(sprintf('%.10F', (float) $value), '0'), '.'));
    }

    public static function add(string $a, string $b): string
    {
        return bcadd(self::of($a), self::of($b), self::WORK);
    }

    public static function sub(string $a, string $b): string
    {
        return bcsub(self::of($a), self::of($b), self::WORK);
    }

    public static function mul(string|int $a, string|int $b): string
    {
        return bcmul(self::of($a), self::of($b), self::WORK);
    }

    public static function div(string|int $a, string|int $b): string
    {
        return bcdiv(self::of($a), self::of($b), self::WORK);
    }

    public static function cmp(string|int $a, string|int $b): int
    {
        return bccomp(self::of($a), self::of($b), self::WORK);
    }

    /** Round half away from zero to $scale decimals; always returns exactly $scale decimals. */
    public static function round(string|int $value, int $scale): string
    {
        $value = self::of($value);
        $half = '0.'.str_repeat('0', $scale).'5';
        $shifted = str_starts_with($value, '-') ? bcsub($value, $half, self::WORK) : bcadd($value, $half, self::WORK);
        $rounded = bcadd($shifted, '0', $scale); // bcadd truncates towards zero

        return $rounded === '-'.bcadd('0', '0', $scale) ? bcadd('0', '0', $scale) : $rounded;
    }

    public static function max(string $a, string $b): string
    {
        return self::cmp($a, $b) >= 0 ? self::of($a) : self::of($b);
    }
}
