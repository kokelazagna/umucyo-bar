<?php

namespace App\Enums;

/** Mirrors the enum column(s) sale_items.line_status exactly. */
enum SaleLineStatus: string
{
    case Active = 'active';
    case Void = 'void';
}
