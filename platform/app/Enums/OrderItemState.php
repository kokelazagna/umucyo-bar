<?php

namespace App\Enums;

/** Mirrors the enum column(s) order_items.state exactly. */
enum OrderItemState: string
{
    case Draft = 'draft';
    case Served = 'served';
    case Void = 'void';
}
