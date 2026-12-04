<?php

namespace App\Enums;

/** Mirrors the enum column(s) orders.sales_channel (upper case in the schema) exactly. */
enum SalesChannel: string
{
    case Table = 'TABLE';
    case WalkIn = 'WALK_IN';
}
