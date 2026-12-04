<?php

namespace App\Enums;

/** Mirrors the enum column(s) sales.status exactly. */
enum SaleStatus: string
{
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Open = 'open';
}
