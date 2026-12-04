<?php

namespace App\Enums;

/** Mirrors the enum column(s) orders.state exactly. */
enum OrderState: string
{
    case Draft = 'draft';
    case Served = 'served';
    case Closed = 'closed';
}
