<?php

namespace App\Enums;

/** Mirrors the enum column user_preferences.theme exactly (B13 G8). */
enum Theme: string
{
    case System = 'system';
    case Light = 'light';
    case Dark = 'dark';
}
