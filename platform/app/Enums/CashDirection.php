<?php

namespace App\Enums;

/** Mirrors the enum column(s) cash_transactions.direction exactly. */
enum CashDirection: string
{
    case In = 'in';
    case Out = 'out';
}
