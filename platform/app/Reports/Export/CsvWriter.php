<?php

namespace App\Reports\Export;

/**
 * Legacy report_download() CSV: a UTF-8 BOM, then one fputcsv line per
 * matrix line, streamed (constant memory, B9 §6.5). Text that a spreadsheet would
 * run as a formula gets a leading apostrophe (O27); numbers are written as they are.
 * Title and header lines are the app's own labels and stay exactly as the legacy app wrote them.
 */
final class CsvWriter
{
    /**
     * @param  iterable<array{0: list<array{v: mixed, t: string}>, 1: string}>  $lines
     * @param  resource  $out
     */
    public static function write(iterable $lines, $out): void
    {
        fwrite($out, "\xEF\xBB\xBF");
        foreach ($lines as [$cells, $style]) {
            // Titles and column headers are the app's own words ("+ Cash sales", legacy parity); only data is guarded.
            $guard = ! in_array($style, ['header', 'title'], true);
            fputcsv($out, array_map(fn (array $cell) => $guard ? self::safe($cell['v']) : $cell['v'], $cells), ',', '"', '\\');
        }
    }

    /** "=SUM(A1)", "+cmd", "@x" or "-x" as text would run as a formula when opened; "-500" stays a number. */
    public static function safe(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($value)
            ? "'".$value : $value;
    }
}
