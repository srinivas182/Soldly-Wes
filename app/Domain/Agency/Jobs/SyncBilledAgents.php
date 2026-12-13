<?php

namespace App\Domain\Agency\Jobs;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Subscriptions\AgencyBilling;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Re-counts an agency's billed agents after a team or agent-website change (Sprint 30.1).
 * Several changes in a row become one Stripe update.
 */
class SyncBilledAgents implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $agencyId) {}

    public function uniqueId(): string
    {
        return (string) $this->agencyId;
    }

    public function handle(AgencyBilling $billing): void
    {
        $agency = Agency::query()->find($this->agencyId);
        if ($agency !== null) {
            $billing->syncAgents($agency);
        }
    }
}
