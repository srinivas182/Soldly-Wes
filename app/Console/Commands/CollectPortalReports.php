<?php

namespace App\Console\Commands;

use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Connectors\ConnectorRegistry;
use App\Domain\Syndication\Connectors\PortalUnavailable;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Jobs\SendToPortal;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\PortalAccounts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Collects the portals' verdicts on uploads still being processed (REA reports, Domain processing reports). */
class CollectPortalReports extends Command
{
    protected $signature = 'soldly:portals:reports';

    protected $description = 'Collect processing reports for listings sent to the portals';

    public function handle(ConnectorRegistry $connectors, PortalAccounts $accounts): int
    {
        $done = 0;
        ListingPortalState::query()->with('portal')->where('status', PortalListingStatus::Sending->value)->whereNotNull('report_ref')
            ->orderBy('updated_at')->limit(500)->get()
            ->each(function (ListingPortalState $state) use ($connectors, $accounts, &$done): void {
                $listing = Listing::acrossAgencies()->find($state->listing_id);
                $portal = $state->portal;
                $account = $listing !== null && $portal !== null ? $accounts->for($listing, $portal) : null;
                if ($listing === null || $portal === null || $account === null) {
                    return;
                }
                try {
                    $result = $connectors->for($portal, $account)->report($listing, $portal, $account, $state);
                } catch (PortalUnavailable) {
                    return; // next run
                }
                if ($result !== null) {
                    SendToPortal::apply($state, $result);
                    DB::table('portal_deliveries')->insert(['listing_id' => $state->listing_id, 'portal_id' => $state->portal_id, 'action' => 'report', 'outcome' => $result->status->value,
                        'message' => $result->message, 'reference' => $state->report_ref, 'response_code' => null, 'duration_ms' => 0, 'created_at' => now()]);
                    $done++;
                }
            });
        $this->info("{$done} reports collected.");

        return self::SUCCESS;
    }
}
