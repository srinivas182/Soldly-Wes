<?php

namespace App\Domain\Marketplace;

use App\Domain\Ads\Ads;
use App\Domain\Buyer\Matching\DemandCounter;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketplace\Models\SellerReport;
use App\Domain\Marketplace\Notifications\SellerWeeklyReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The weekly seller report (Sprint 10.5): views and enquiries on SoldSolo, portal views where the
 * portal gives them (decision 11), inspections and attendees, offers, buyer demand, and one plain
 * suggestion. Emailed on Monday and shown on the seller's dashboard.
 */
class SellerReports
{
    public function __construct(private readonly DemandCounter $demand) {}

    /** The start of "this week so far": the last seven days, today included (Sprint 24.2). */
    public static function lastSevenDays(): Carbon
    {
        return now('Australia/Sydney')->subDays(6)->startOfDay();
    }

    public function build(Listing $listing, Carbon $weekStarting, bool $keep = true): SellerReport
    {
        $from = $weekStarting->copy()->startOfDay();
        $to = $from->copy()->addDays(7);
        $range = [$from->toDateString(), $to->copy()->subDay()->toDateString()];

        $soldlyViews = (int) DB::table('listing_views')->where('listing_id', $listing->id)->whereBetween('date', $range)->sum('views');
        $enquiries = DB::table('enquiries')->where('listing_id', $listing->id)->whereBetween('received_at', [$from, $to])->selectRaw('source, count(*) as n')->groupBy('source')->pluck('n', 'source');
        $portals = DB::table('listing_portal_stats as s')->join('portals as p', 'p.id', '=', 's.portal_id')->where('s.listing_id', $listing->id)->whereBetween('s.date', $range)
            ->groupBy('p.name')->selectRaw('p.name as portal, sum(s.views) as views')->get()
            ->map(fn ($r) => ['portal' => (string) $r->portal, 'views' => (int) $r->views])->values()->all();
        $inspections = DB::table('inspections')->where('listing_id', $listing->id)->whereNull('cancelled_at')->whereBetween('starts_at', [$from, $to])->count();
        $attendees = DB::table('inspection_attendances')->where('listing_id', $listing->id)->whereBetween('checked_in_at', [$from, $to])->count();
        $offers = DB::table('offers')->where('listing_id', $listing->id)->whereBetween('created_at', [$from, $to])->count();
        $upcoming = DB::table('inspections')->where('listing_id', $listing->id)->whereNull('cancelled_at')->where('starts_at', '>', now())->exists();
        $demand = $this->demand->forListing($listing);

        $figures = [
            'soldly_views' => $soldlyViews,
            'soldly_enquiries' => (int) collect($enquiries)->only(['soldly', 'storefront'])->sum(),
            'portal_enquiries' => (int) collect($enquiries)->except(['soldly', 'storefront'])->sum(),
            'portals' => $portals,
            'inspections' => $inspections,
            'attendees' => $attendees,
            'offers' => $offers,
            'buyers' => (int) $demand['total'],
            // Campaigns sent this week (Sprint 12.5): people reached on social media and emails sent.
            'campaign_reach' => (int) DB::table('campaign_items')->join('campaigns', 'campaigns.id', '=', 'campaign_items.campaign_id')->where('campaigns.listing_id', $listing->id)
                ->whereBetween('campaign_items.sent_at', [$from, $to])->whereIn('campaign_items.channel', ['facebook', 'instagram', 'linkedin'])->get(['campaign_items.metrics'])
                ->sum(fn ($row) => (int) (json_decode((string) $row->metrics, true)['reach'] ?? 0)),
            'campaign_emails' => DB::table('campaign_recipients')->join('campaign_items', 'campaign_items.id', '=', 'campaign_recipients.campaign_item_id')
                ->join('campaigns', 'campaigns.id', '=', 'campaign_items.campaign_id')->where('campaigns.listing_id', $listing->id)->whereBetween('campaign_recipients.sent_at', [$from, $to])->count(),
        ];
        // Paid ads for the home so far (Sprint 33.8).
        if (($ads = app(Ads::class)->forListing($listing->id)) !== null) {
            $figures += ['ad_reach' => $ads['reach'], 'ad_clicks' => $ads['clicks'], 'ad_enquiries' => $ads['enquiries']];
        }
        $views = $soldlyViews + array_sum(array_column($portals, 'views'));
        $enquiryTotal = $figures['soldly_enquiries'] + $figures['portal_enquiries'];
        $suggestion = match (true) {
            $offers > 0 => 'You have offers. Look at them in your offers room and reply within a day, so buyers stay keen.',
            ! $upcoming && $listing->status === ListingStatus::Active => 'You have no open homes coming up. Add one for this weekend: most buyers want to see the home first.',
            $views >= 200 && $enquiryTotal === 0 => 'Plenty of people are looking but nobody has asked a question. Check your price guide and first photo.',
            $attendees > 0 => 'People came through but haven\'t offered yet. Follow up with them, or ask a local agent to negotiate for you.',
            default => 'Keep your listing fresh: answer enquiries quickly and update your photos if the season has changed.',
        };

        if (! $keep) {
            return new SellerReport(['listing_id' => $listing->id, 'week_starting' => $from->toDateString(), 'figures' => $figures, 'suggestion' => $suggestion]);
        }

        return SellerReport::query()->updateOrCreate(['listing_id' => $listing->id, 'week_starting' => $from->toDateString()], ['figures' => $figures, 'suggestion' => $suggestion]);
    }

    /** Every Monday: last week's report for each private seller with a live listing. Returns reports sent. */
    public function sendWeekly(?Carbon $now = null): int
    {
        $now ??= now('Australia/Sydney');
        $week = $now->copy()->startOfWeek()->subWeek();
        $sent = 0;
        Listing::acrossAgencies()->whereNull('agency_id')->whereNotNull('seller_id')->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value])
            ->with('seller')->each(function (Listing $listing) use ($week, &$sent): void {
                $report = $this->build($listing, $week);
                if ($report->sent_at !== null || $listing->seller === null) {
                    return;
                }
                $listing->seller->notify(new SellerWeeklyReport($listing, $report));
                $report->forceFill(['sent_at' => now()])->save();
                $sent++;
            });

        return $sent;
    }
}
