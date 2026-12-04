<?php

namespace App\Enums;

/** Mirrors the enum column(s) sync_log.status exactly. */
enum SyncStatus: string
{
    case Processing = 'processing';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
}
