<?php

namespace App\Enums;

/** Mirrors the enum column organization_user.status exactly. */
enum MembershipStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
}
