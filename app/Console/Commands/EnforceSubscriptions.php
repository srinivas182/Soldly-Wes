<?php

namespace App\Console\Commands;

use App\Domain\Agency\Subscriptions\AgencyBilling;
use Illuminate\Console\Command;

/** Pauses trials that ended without a card and subscriptions whose payment grace ran out. */
class EnforceSubscriptions extends Command
{
    protected $signature = 'soldly:subscriptions:enforce';

    protected $description = 'Pause ended trials and overdue subscriptions';

    public function handle(AgencyBilling $billing): int
    {
        $this->info('Paused or cancelled '.$billing->enforce().' subscriptions.');

        return self::SUCCESS;
    }
}
