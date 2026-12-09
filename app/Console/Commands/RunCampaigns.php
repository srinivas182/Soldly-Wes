<?php

namespace App\Console\Commands;

use App\Domain\Campaigns\Campaigns;
use App\Domain\Campaigns\SocialConnect;
use Illuminate\Console\Command;

/** Sends campaigns that are due and refreshes social results (Sprint 12.5). */
class RunCampaigns extends Command
{
    protected $signature = 'soldly:campaigns:run';

    protected $description = 'Send due campaigns and refresh their results';

    public function handle(Campaigns $campaigns, SocialConnect $social): int
    {
        $this->info($campaigns->tick().' campaigns sent; '.$social->refreshMetrics().' posts refreshed.');

        return self::SUCCESS;
    }
}
