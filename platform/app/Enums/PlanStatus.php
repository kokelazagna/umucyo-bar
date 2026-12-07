<?php

namespace App\Enums;

/** Mirrors the enum column plans.status exactly (B13 G6). */
enum PlanStatus: string
{
    case Active = 'active';
    case Retired = 'retired';
}
