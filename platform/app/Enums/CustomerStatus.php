<?php

namespace App\Enums;

/** Mirrors the enum column(s) customers.status exactly. */
enum CustomerStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Blocked = 'blocked';
}
