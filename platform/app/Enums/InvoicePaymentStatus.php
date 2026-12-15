<?php

namespace App\Enums;

/** Mirrors platform_invoice_payments.status exactly (D-115, billing). */
enum InvoicePaymentStatus: string
{
    case Recorded = 'recorded';
    case Void = 'void';
}
