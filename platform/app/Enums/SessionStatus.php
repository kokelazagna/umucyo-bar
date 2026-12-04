<?php

namespace App\Enums;

/** Mirrors the enum column(s) cash_sessions.status, table_sessions.status exactly. */
enum SessionStatus: string
{
    case Open = 'open';
    case Closed = 'closed';
}
