<?php

namespace App\Enums;

/** Mirrors platform_invoices.period exactly (D-115, billing). */
enum InvoicePeriod: string
{
    case Month = 'month';
    case Year = 'year';
}
