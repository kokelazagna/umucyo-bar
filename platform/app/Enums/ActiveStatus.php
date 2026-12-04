<?php

namespace App\Enums;

/** Mirrors the enum column(s) Status of categories, expense categories, products, suppliers and users. exactly. */
enum ActiveStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
}
