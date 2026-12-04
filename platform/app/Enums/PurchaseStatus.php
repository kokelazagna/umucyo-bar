<?php

namespace App\Enums;

/** Mirrors the enum column(s) purchases.status exactly. */
enum PurchaseStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
}
