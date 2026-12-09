<?php

namespace App\Console\Commands;

use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Jobs\SendToPortal;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use Illuminate\Console\Command;

/**
 * Juwai prices are in US dollars, so each agency's Juwai file is sent again every day after the
 * Reserve Bank publishes its rate (Sprint 13.5). One listing per agency is enough: every upload
 * carries the agency's complete Juwai file.
 */
class RefreshJuwai extends Command
{
    protected $signature = 'soldly:juwai:refresh';

    protected $description = 'Send each agency\'s Juwai file again at today\'s exchange rate';

    public function handle(): int
    {
        $portal = Portal::query()->where('connector', 'juwai')->where('is_active', true)->first();
        if ($portal === null) {
            return self::SUCCESS;
        }
        $sent = 0;
        $states = ListingPortalState::query()->where('listing_portal_states.portal_id', $portal->id)->where('listing_portal_states.status', PortalListingStatus::Live->value)
            ->join('listings', 'listings.id', '=', 'listing_portal_states.listing_id')
            ->selectRaw('listings.agency_id, min(listing_portal_states.id) as id')->groupBy('listings.agency_id')->pluck('id');
        foreach ($states as $id) {
            ListingPortalState::query()->whereKey((int) $id)->update(['status' => PortalListingStatus::Queued->value, 'attempts' => 0, 'updated_at' => now()]);
            SendToPortal::dispatch((int) $id);
            $sent++;
        }
        $this->info("Juwai files queued for {$sent} agencies.");

        return self::SUCCESS;
    }
}
