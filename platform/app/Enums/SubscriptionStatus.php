<?php

namespace App\Enums;

/** Mirrors the enum column organization_subscriptions.status exactly (B13 G6). Informational only. */
enum SubscriptionStatus: string
{
    case Trial = 'trial';
    case Active = 'active';
    case PastDue = 'past_due';
    case Cancelled = 'cancelled';
}
