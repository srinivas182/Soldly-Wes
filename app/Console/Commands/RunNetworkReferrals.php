<?php

namespace App\Console\Commands;

use App\Domain\Network\Payouts;
use App\Domain\Network\Referrals;
use Illuminate\Console\Command;

/** Agent networks (Sprint 18.3): unanswered referrals go back to the network; payout runs on each network's schedule. */
class RunNetworkReferrals extends Command
{
    protected $signature = 'soldly:network:referrals {--payouts : Also make the payout runs that are due}';

    protected $description = 'Return unanswered referrals to the network, and make payout runs that are due';

    public function handle(Referrals $referrals, Payouts $payouts): int
    {
        $this->info('Referrals returned to the network: '.$referrals->expire().'.');
        if ($this->option('payouts')) {
            $this->info('Payout runs made: '.$payouts->due().'.');
        }

        return self::SUCCESS;
    }
}
