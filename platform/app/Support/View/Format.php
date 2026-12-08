<?php

namespace App\Support\View;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Display formatting for Blade views (F0). Presentation only: it never rounds
 * or changes a stored amount, it only renders one.
 *
 * Money follows the legacy rwf() helper (app/Helpers/app_helper.php:52):
 * number_format($amount, 0).' RWF' → "1,500 RWF". Dates are shown in the
 * application timezone (Africa/Kigali), whatever timezone the value carries.
 */
final class Format
{
    public const CURRENCY = 'RWF';

    public static function money(int|float|string|null $amount): string
    {
        return self::number($amount).' '.self::CURRENCY;
    }

    public static function number(int|float|string|null $value, int $decimals = 0): string
    {
        return number_format((float) ($value ?? 0), $decimals);
    }

    /** Chart axes only: 1500 → "1.5k", 1000000 → "1M". Never for amounts a user must read exactly. */
    public static function compact(int|float|string|null $value): string
    {
        $value = (float) ($value ?? 0);
        foreach ([1_000_000_000 => 'B', 1_000_000 => 'M', 1_000 => 'k'] as $size => $suffix) {
            if (abs($value) >= $size) {
                return rtrim(rtrim(number_format($value / $size, 1), '0'), '.').$suffix;
            }
        }

        return number_format($value);
    }

    /** "7 Dec 2026" */
    public static function date(DateTimeInterface|string|null $value): string
    {
        return $value === null ? '' : self::local($value)->format('j M Y');
    }

    /** "7 Dec 2026, 14:05" */
    public static function dateTime(DateTimeInterface|string|null $value): string
    {
        return $value === null ? '' : self::local($value)->format('j M Y, H:i');
    }

    /** ISO 8601 for <time datetime="…">. */
    public static function iso(DateTimeInterface|string|null $value): string
    {
        return $value === null ? '' : self::local($value)->toIso8601String();
    }

    private static function local(DateTimeInterface|string $value): Carbon
    {
        return Carbon::parse($value)->setTimezone((string) config('app.timezone'));
    }
}
