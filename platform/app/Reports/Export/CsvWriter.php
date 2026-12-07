<?php

namespace App\Reports\Export;

/**
 * Legacy report_download() CSV: a UTF-8 BOM, then one fputcsv line per
 * matrix line, streamed (constant memory, B9 §6.5).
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
        foreach ($lines as [$cells]) {
            fputcsv($out, array_map(fn (array $cell) => $cell['v'], $cells), ',', '"', '\\');
        }
    }
}
