<?php

namespace App\Enums;

/** Mirrors the enum column(s) organizations.status exactly. */
enum OrganizationStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
}
