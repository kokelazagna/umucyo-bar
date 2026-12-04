<?php

namespace App\Http\Controllers\Catalog;

use Illuminate\Http\Request;

/** Page size: legacy PER_PAGE (12) by default, `per_page` 1–100 allowed. */
final class PerPage
{
    public const DEFAULT = 12;

    public static function from(Request $request): int
    {
        $size = (int) $request->query('per_page', (string) self::DEFAULT);

        return max(1, min(100, $size));
    }
}
