<?php

namespace App\Enums;

/** Mirrors the enum column(s) bar_tables.status exactly. */
enum BarTableStatus: string
{
    case Available = 'available';
    case Occupied = 'occupied';
    case Reserved = 'reserved';
    case OutOfService = 'out_of_service';
}
