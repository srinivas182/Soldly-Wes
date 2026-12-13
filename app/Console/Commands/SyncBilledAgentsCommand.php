<?php

namespace App\Console\Commands;

use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use Illuminate\Console\Command;

/** Daily check that every agency is billed for the agents it has today (Sprint 30.1). */
class SyncBilledAgentsCommand extends Command
{
    protected $signature = 'soldly:subscriptions:sync-agents';

    protected $description = 'Re-count billed agents for every agency subscription';

    public function handle(AgencyBilling $billing): int
    {
        $count = 0;
        AgencySubscription::query()->with('agency')->whereNull('ended_at')->chunkById(100, function ($subscriptions) use ($billing, &$count) {
            foreach ($subscriptions as $subscription) {
                $billing->syncAgents($subscription->agency);
                $count++;
            }
        });
        $this->info("Checked {$count} subscriptions.");

        return self::SUCCESS;
    }
}
