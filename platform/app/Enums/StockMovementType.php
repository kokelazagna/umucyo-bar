<?php

namespace App\Enums;

/** Mirrors the enum column(s) stock_movements.movement_type exactly. */
enum StockMovementType: string
{
    case Purchase = 'purchase';
    case Sale = 'sale';
    case SaleCancel = 'sale_cancel';
    case PurchaseCancel = 'purchase_cancel';
    case Damaged = 'damaged';
    case Expired = 'expired';
    case Missing = 'missing';
    case Returned = 'returned';
    case Correction = 'correction';
}
