<?php

namespace App\Enums;

/** Mirrors the enum column(s) payments.method, debt_payments.method, expenses.payment_method exactly. */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case MobileMoney = 'mobile_money';
    case Bank = 'bank';
}
