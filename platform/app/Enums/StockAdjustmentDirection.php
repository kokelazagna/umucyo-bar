<?php

namespace App\Enums;

/** Mirrors the enum column(s) stock_adjustments.direction exactly. */
enum StockAdjustmentDirection: string
{
    case Increase = 'increase';
    case Decrease = 'decrease';
}
