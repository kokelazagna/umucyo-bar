<?php

namespace App\Enums;

/** Mirrors the enum column(s) payments.method, debt_payments.method, expenses.payment_method exactly. */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case MobileMoney = 'mobile_money';
    case Bank = 'bank';
    case Card = 'card'; // B13 G5 (D-056): counted like bank, never drawer cash
}
