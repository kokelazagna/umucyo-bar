<?php

namespace App\Enums;

/** Mirrors platform_invoice_lines.kind exactly (D-115, billing). */
enum InvoiceLineKind: string
{
    case Plan = 'plan';
    case Setup = 'setup';
}
