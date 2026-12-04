<?php

namespace App\Enums;

/** Mirrors the enum column platform_admins.status exactly. */
enum PlatformAdminStatus: string
{
    case Active = 'active';
    case Disabled = 'disabled';
}
