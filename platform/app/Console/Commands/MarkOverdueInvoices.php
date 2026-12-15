<?php

namespace App\Console\Commands;

use App\Support\Billing\PlatformBilling;
use Illuminate\Console\Command;

/**
 * D-115 step C: daily (routes/console.php). Subscriptions (trial or active) of organizations with an issued
 * invoice past its due date become Past due. Access is still blocked only by Suspend (Q5).
 */
class MarkOverdueInvoices extends Command
{
    protected $signature = 'umucyo:billing:mark-overdue';

    protected $description = 'Set subscriptions with an overdue invoice to Past due (billing records, D-115)';

    public function handle(PlatformBilling $billing): int
    {
        $this->info($billing->markOverdue().' subscription(s) set to Past due.');

        return self::SUCCESS;
    }
}
