<?php

namespace App\Enums;

/** Mirrors the enum column(s) stock_adjustments.adjustment_type exactly. */
enum StockAdjustmentType: string
{
    case Damaged = 'damaged';
    case Expired = 'expired';
    case Missing = 'missing';
    case Returned = 'returned';
    case Correction = 'correction';
}
