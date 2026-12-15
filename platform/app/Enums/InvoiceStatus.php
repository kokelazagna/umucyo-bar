<?php

namespace App\Enums;

/** Mirrors platform_invoices.status (overdue is derived) exactly (D-115, billing). */
enum InvoiceStatus: string
{
    case Issued = 'issued';
    case Paid = 'paid';
    case Void = 'void';
}
