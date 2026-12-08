<?php

namespace App\Http\Controllers\Feeds;

use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Reaxml\PortalChecks;
use App\Domain\Syndication\Reaxml\ReaxmlExporter;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * The pull feed for portals that collect listings: an agency's listings selected for that
 * portal, plus recent withdrawals and sales so the portal sees them come off. The secret token
 * in the address is the key; it can be changed in one click.
 */
class ReaxmlFeedController extends Controller
{
    public function __invoke(string $token, ReaxmlExporter $exporter, PortalChecks $checks): Response
    {
        $account = AgencyPortalAccount::query()->withoutGlobalScopes()->with('portal')->where('feed_token', $token)->first();
        $portal = $account?->portal;
        abort_if($account === null || $portal === null, 404);

        $houseAgency = config('syndication.house_agency_id');
        $tail = now()->subDays((int) config('syndication.feed_tail_days', 30));
        $states = ListingPortalState::query()->where('portal_id', $account->portal_id)
            ->whereNotIn('status', [PortalListingStatus::NotSelected->value, PortalListingStatus::OnHold->value])
            ->pluck('listing_id');

        $listings = Listing::acrossAgencies()->whereIn('id', $states)
            ->where(fn ($q) => $q->where('agency_id', $account->agency_id)
                ->when($houseAgency !== null && (int) $houseAgency === $account->agency_id, fn ($q) => $q->orWhereNull('agency_id')))
            ->where(fn ($q) => $q->whereIn('status', ['active', 'under_offer'])->orWhere('updated_at', '>=', $tail))
            ->with('media')
            ->get()
            ->filter(fn (Listing $l) => ! in_array($l->status->value, ['active', 'under_offer'], true) || ! PortalChecks::blocks($checks->for($l, $portal)));

        $sent = $listings->pluck('id')->all();
        ListingPortalState::query()->where('portal_id', $account->portal_id)->whereIn('listing_id', $sent)
            ->update(['last_sent_at' => now(), 'updated_at' => now()]);
        ListingPortalState::query()->where('portal_id', $account->portal_id)->whereIn('listing_id', $sent)->where('status', PortalListingStatus::Queued->value)
            ->update(['status' => PortalListingStatus::Live->value, 'last_live_at' => now()]);
        $account->forceFill(['last_synced_at' => now()])->save();

        return response($exporter->document($listings->all(), $account->portal_agency_id), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
