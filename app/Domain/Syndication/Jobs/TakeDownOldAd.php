<?php

namespace App\Domain\Syndication\Jobs;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Connectors\ConnectorRegistry;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * The listing moved between the agency's own portal account and Soldly's (Sprint 31.1): once the
 * new ad is live, the old one comes down, so buyers never see it twice and never see it missing.
 */
class TakeDownOldAd implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public readonly int $stateId) {}

    public function handle(ConnectorRegistry $connectors): void
    {
        $state = ListingPortalState::query()->with('portal')->find($this->stateId);
        $listing = $state !== null ? Listing::acrossAgencies()->find($state->listing_id) : null;
        if ($state === null || $state->moved_from === null || $listing === null || $state->portal === null) {
            return;
        }
        $from = $state->moved_from;
        $old = AgencyPortalAccount::query()->withoutGlobalScopes()->where('agency_id', (int) $from['agency_id'])->where('portal_id', $state->portal_id)->first();
        if ($old !== null && $old->status === 'connected') {
            $gone = $listing->replicate();
            $gone->id = $listing->id;
            $gone->public_id = $listing->public_id;
            $gone->setAttribute('status', ListingStatus::Withdrawn);
            $oldState = $state->replicate();
            $oldState->external_id = $from['external_id'];
            $connectors->for($state->portal, $old)->send($gone, $state->portal, $old, $oldState); // a failure is retried
        }
        $state->forceFill(['moved_from' => null])->saveQuietly();
    }
}
