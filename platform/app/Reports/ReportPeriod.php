<?php

namespace App\Reports;

use Illuminate\Support\Carbon;

/**
 * The report dates, as legacy report_controller.php report_show() and
 * report_default_dates(): a typed date is used only when it is a real
 * YYYY-MM-DD date, otherwise the report's default; from > to is swapped.
 * "Today" is the application clock (Africa/Kigali, the same day as the
 * database session at +02:00, B9 §7).
 */
final class ReportPeriod
{
    private function __construct(
        public readonly string $from,
        public readonly string $to,
        public readonly string $label,
        public readonly string $today,
    ) {}

    public static function resolve(string $kind, string $default, mixed $from, mixed $to, ?Carbon $now = null): self
    {
        $now ??= Carbon::now();
        $today = $now->format('Y-m-d');
        [$defaultFrom, $defaultTo] = match ($default) {
            'month' => [$now->format('Y-m-01'), $today],
            'weeks' => [$now->copy()->subDays(55)->format('Y-m-d'), $today],
            'year' => [$now->format('Y-01-01'), $today],
            default => [$today, $today],
        };
        $from = self::isDate($from) ? $from : $defaultFrom;
        $to = self::isDate($to) ? $to : $defaultTo;
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $label = $kind === 'range' ? ($from === $to ? $from : $from.' to '.$to) : 'as of '.$today;

        return new self($from, $to, $label, $today);
    }

    /** Legacy is_valid_date(). */
    public static function isDate(mixed $value): bool
    {
        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) === 1
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /** @return array{0: string, 1: string} legacy report_day_bounds() */
    public function dayBounds(): array
    {
        return [$this->from.' 00:00:00', $this->to.' 23:59:59'];
    }
}
