<?php

namespace App\Enums;

/** Mirrors the enum column(s) customer_debts.status exactly. */
enum DebtStatus: string
{
    case Open = 'open';
    case Partial = 'partial';
    case Paid = 'paid';
    case Cancelled = 'cancelled';
}
