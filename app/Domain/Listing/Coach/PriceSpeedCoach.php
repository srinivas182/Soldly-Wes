<?php

namespace App\Domain\Listing\Coach;

use App\Domain\Listing\Coach\Models\ListingCoachCheck;
use App\Domain\Listing\Coach\Notifications\CoachWeekly;
use App\Domain\Listing\Coach\Notifications\StaleListingAlert;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The price and speed coach (Sprint 16.1). Once a week, and when the seller asks, it compares a
 * live sale with similar homes on SoldSolo and with what its own buyers did and said, and gives one
 * plain recommendation with the reasons and figures behind it.
 *
 * Rules decide; there is no AI. It never names a price to advertise: it shows what buyers said and
 * how similar homes went, and the seller decides (any new price guide must still meet the
 * underquoting rules, Sprint 7).
 */
class PriceSpeedCoach
{
    /** Similar homes are within this share of the price guide, either way. */
    private const PRICE_BAND = 0.25;

    private const MIN_SIMILAR = 3;

    /** @var list<string> */
    public const LIVE = [ListingStatus::Active->value, ListingStatus::UnderOffer->value];

    public function check(Listing $listing, ?Carbon $now = null, bool $keep = true): ListingCoachCheck
    {
        $now ??= now();
        $f = $this->figures($listing, $now);
        $b = $this->benchmark($listing, $now);
        [$recommendation, $headline, $reasons] = $this->decide($listing, $f, $b);
        $attributes = ['recommendation' => $recommendation, 'headline' => $headline, 'reasons' => $reasons, 'figures' => $f, 'benchmark' => $b];
        $week = $now->copy()->timezone('Australia/Sydney')->startOfWeek()->toDateString();
        if (! $keep) {
            return new ListingCoachCheck(['listing_id' => $listing->id, 'week_starting' => $week, ...$attributes]);
        }

        return ListingCoachCheck::query()->updateOrCreate(['listing_id' => $listing->id, 'week_starting' => $week], $attributes);
    }

    public function latest(Listing $listing): ?ListingCoachCheck
    {
        return ListingCoachCheck::query()->where('listing_id', $listing->id)->latest('week_starting')->first();
    }

    /**
     * Monday morning: a check for every live sale. Private sellers in an agency-run private sale get
     * it by email; sellers on SoldSolo's own storefront get it inside their weekly report.
     */
    public function weekly(?Carbon $now = null): int
    {
        $n = 0;
        $this->liveListings()->each(function (Listing $listing) use ($now, &$n): void {
            $check = $this->check($listing, $now);
            $n++;
            if ($listing->seller_id !== null && $listing->agency_id !== null && $check->sent_at === null) {
                $seller = User::query()->find($listing->seller_id);
                if ($seller !== null) {
                    $seller->notify(new CoachWeekly($listing, $check));
                    $check->forceFill(['sent_at' => now()])->save();
                }
            }
        });

        return $n;
    }

    /**
     * Every morning: an alert at day 21 and again at day 35 when a home has no offers and
     * enquiries are falling. Each alert goes once, to the seller, or to the listing agent.
     */
    public function staleAlerts(?Carbon $now = null): int
    {
        $now ??= now();
        $sent = 0;
        $this->liveListings()->whereNotNull('listed_at')->where('listed_at', '<=', $now->copy()->subDays(21))->each(function (Listing $listing) use ($now, &$sent): void {
            $f = $this->figures($listing, $now);
            if ($f['offers_ever'] > 0 || $f['enquiries_week'] > $f['enquiries_prev']) {
                return;
            }
            $kind = $f['days_on_market'] >= 35 ? 'stale_35' : 'stale_21';
            $inserted = DB::table('listing_coach_alerts')->insertOrIgnore(['listing_id' => $listing->id, 'kind' => $kind, 'created_at' => now()]);
            if ($inserted === 0) {
                return;
            }
            $check = $this->check($listing, $now);
            $to = User::query()->find($listing->seller_id ?? $listing->lead_agent_id);
            $to?->notify(new StaleListingAlert($listing, $check, $f['days_on_market']));
            $sent++;
        });

        return $sent;
    }

    // ---- Figures ---------------------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    public function figures(Listing $listing, Carbon $now): array
    {
        $day = fn (int $daysAgo) => $now->copy()->timezone('Australia/Sydney')->subDays($daysAgo)->toDateString();
        $views = fn (int $from, int $to) => (int) DB::table('listing_views')->where('listing_id', $listing->id)->where('date', '>', $day($from))->where('date', '<=', $day($to))->sum('views')
            + (int) DB::table('listing_portal_stats')->where('listing_id', $listing->id)->where('date', '>', $day($from))->where('date', '<=', $day($to))->sum('views');
        $enquiries = fn (int $from, int $to) => DB::table('enquiries')->where('listing_id', $listing->id)->where('received_at', '>', $now->copy()->subDays($from))->where('received_at', '<=', $now->copy()->subDays($to))->count();

        $trend = [];
        for ($w = 5; $w >= 0; $w--) {
            $trend[] = ['week' => $now->copy()->timezone('Australia/Sydney')->subDays(7 * $w + 6)->format('j M'), 'views' => $views(7 * $w + 7, 7 * $w), 'enquiries' => $enquiries(7 * $w + 7, 7 * $w)];
        }
        $opinions = DB::table('inspection_attendances')->where('listing_id', $listing->id)->whereNotNull('feedback')->pluck('feedback')
            ->map(fn ($json) => (string) (json_decode((string) $json, true)['price'] ?? ''))->filter()->countBy();
        $offers = DB::table('offers')->join('offer_versions', 'offer_versions.id', '=', 'offers.current_version_id')->where('offers.listing_id', $listing->id)
            ->get(['offers.status', 'offer_versions.price_cents']);
        $open = $offers->whereIn('status', ['submitted', 'countered']);
        $guide = $listing->price_min !== null ? (int) $listing->price_min : null;
        $upcoming = DB::table('inspections')->where('listing_id', $listing->id)->whereNull('cancelled_at')->where('starts_at', '>', $now)->pluck('id');

        return [
            'days_on_market' => $listing->listed_at !== null ? (int) $listing->listed_at->diffInDays($now) : 0,
            'views_week' => $trend[5]['views'],
            'views_prev' => $trend[4]['views'],
            'enquiries_week' => $trend[5]['enquiries'],
            'enquiries_prev' => $trend[4]['enquiries'],
            'inspections_upcoming' => $upcoming->count(),
            'bookings_upcoming' => DB::table('inspection_bookings')->whereIn('inspection_id', $upcoming)->where('status', 'booked')->count(),
            'attendees' => DB::table('inspection_attendances')->where('listing_id', $listing->id)->count(),
            'price_too_high' => (int) ($opinions['too_high'] ?? 0),
            'price_about_right' => (int) ($opinions['about_right'] ?? 0),
            'price_good_value' => (int) ($opinions['good_value'] ?? 0),
            'offers_open' => $open->count(),
            'offers_ever' => $offers->count(),
            'best_offer' => $open->isNotEmpty() ? intdiv((int) $open->max('price_cents'), 100) : null,
            'offers_under_guide' => $guide !== null ? $offers->filter(fn ($o) => intdiv((int) $o->price_cents, 100) < $guide * 0.9)->count() : 0,
            'price_guide' => $listing->price_display,
            'price_min' => $guide,
            'listing_score' => $listing->listing_score,
            // Only the weeks it has been on the market (Sprint 26.4): never empty weeks before it listed.
            'trend' => array_slice($trend, -max(1, min(6, $listing->listed_at !== null ? intdiv((int) $listing->listed_at->diffInDays($now), 7) + 1 : 6))),
        ];
    }

    /**
     * How similar homes on SoldSolo are doing: the same suburb and price band (widened to the postcode,
     * then the state, until there are enough), counting only figures, never other people's details.
     *
     * @return array<string, mixed>
     */
    public function benchmark(Listing $listing, Carbon $now): array
    {
        foreach (['suburb', 'postcode', 'state'] as $scope) {
            $similar = $this->similar($listing, $scope, $now);
            if ($similar->count() >= self::MIN_SIMILAR) {
                break;
            }
        }
        $ids = $similar->pluck('id');
        $views = DB::table('listing_views')->whereIn('listing_id', $ids)->where('date', '>', $now->copy()->subDays(28)->toDateString())
            ->groupBy('listing_id')->selectRaw('listing_id, sum(views) as n')->pluck('n', 'listing_id');
        $enquiries = DB::table('enquiries')->whereIn('listing_id', $ids)->where('received_at', '>', $now->copy()->subDays(28))
            ->groupBy('listing_id')->selectRaw('listing_id, count(*) as n')->pluck('n', 'listing_id');
        $perWeek = fn (Collection $counts) => $ids->isEmpty() ? null : $this->median($ids->map(fn ($id) => (int) ($counts[$id] ?? 0) / 4));
        $sold = DB::table('sales')->join('listings', 'listings.id', '=', 'sales.listing_id')->whereNotNull('sales.unconditional_at')->whereNotNull('listings.listed_at')
            ->where('sales.unconditional_at', '>', $now->copy()->subYear())->where('listings.listing_type', ListingType::Sale->value)
            ->where(fn ($q) => $listing->suburb_id !== null ? $q->where('listings.suburb_id', $listing->suburb_id) : $q->where('listings.postcode', $listing->postcode))
            ->get(['listings.listed_at', 'sales.unconditional_at'])
            ->map(fn ($r) => Carbon::parse((string) $r->listed_at)->diffInDays(Carbon::parse((string) $r->unconditional_at)));

        return [
            'scope' => $scope,
            'area' => match ($scope) {
                'suburb' => (string) $listing->suburb_name, 'postcode' => 'postcode '.$listing->postcode, default => (string) $listing->state,
            },
            'similar' => $similar->count(),
            'views_week' => $perWeek($views),
            'enquiries_week' => $perWeek($enquiries),
            'sold' => $sold->count(),
            'median_days_to_sell' => $sold->count() >= self::MIN_SIMILAR ? (int) $this->median($sold) : null,
        ];
    }

    /** @return Collection<int, Listing> */
    private function similar(Listing $listing, string $scope, Carbon $now): Collection
    {
        $query = Listing::acrossAgencies()->where('id', '!=', $listing->id)->where('listing_type', ListingType::Sale->value)
            ->whereIn('status', [...self::LIVE, ListingStatus::Sold->value])->whereNotNull('listed_at')->where('listed_at', '>', $now->copy()->subDays(180))
            ->where('listed_at', '<', $now->copy()->subDays(7));
        match ($scope) {
            'suburb' => $listing->suburb_id !== null ? $query->where('suburb_id', $listing->suburb_id) : $query->where('suburb_name', $listing->suburb_name),
            'postcode' => $query->where('postcode', $listing->postcode),
            default => $query->where('state', $listing->state),
        };
        if ($listing->price_min !== null) {
            $query->whereBetween('price_min', [(int) ($listing->price_min * (1 - self::PRICE_BAND)), (int) ($listing->price_min * (1 + self::PRICE_BAND))]);
        } elseif ($listing->bedrooms !== null) {
            $query->whereBetween('bedrooms', [$listing->bedrooms - 1, $listing->bedrooms + 1]);
        }

        return $query->limit(200)->get(['id']);
    }

    // ---- The decision ------------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $f
     * @param  array<string, mixed>  $b
     * @return array{0: string, 1: string, 2: list<string>}
     */
    public function decide(Listing $listing, array $f, array $b): array
    {
        $reasons = [];
        $opinions = $f['price_too_high'] + $f['price_about_right'] + $f['price_good_value'];
        $area = $b['area'];
        $benchViews = $b['views_week'];
        $benchEnquiries = $b['enquiries_week'];
        $compare = function (string $what, int $mine, ?float $theirs) use ($b, $area): ?string {
            $words = $mine === 1 ? ['views' => 'view', 'enquiries' => 'enquiry'][$what] ?? $what : $what; // "1 enquiry" (Sprint 26.4)

            return $theirs === null ? null : "You had {$mine} {$words} last week. Similar homes in {$area} average ".round($theirs, 1)." a week ({$b['similar']} homes on ".Brand::name().').';
        };
        $sold = $b['median_days_to_sell'] !== null ? "Homes like yours in {$area} sold in a median of {$b['median_days_to_sell']} days. Yours has been on the market {$f['days_on_market']} days." : null;

        if ($f['offers_open'] > 0) {
            $reasons[] = $f['offers_open'] === 1 ? 'You have an offer waiting for your answer.' : "You have {$f['offers_open']} offers waiting for your answer.";
            if ($f['best_offer'] !== null && $f['price_min'] !== null) {
                $gap = (int) round(100 * ($f['price_min'] - $f['best_offer']) / max(1, $f['price_min']));
                $reasons[] = $gap > 0 ? "The best offer is {$gap}% under the bottom of your price guide." : 'The best offer is at or above your price guide.';
            }
            $reasons[] = 'Buyers lose interest quickly. Reply within a day, even if it\'s a counter-offer.';

            return ['answer_offers', 'Answer your offers within a day', $reasons];
        }
        // Under offer with nothing left to answer: the job now is the contract, not the campaign (Sprint 26.4).
        if ($listing->status === ListingStatus::UnderOffer) {
            return ['under_offer', 'You\'ve accepted an offer: now follow it to settlement', [
                'Your home is under offer. Keep track of the contract, deposit and conditions in Legal and documents.',
                'Keep in touch with the other buyers who were interested. If this sale falls through, they are the first people to call.',
            ]];
        }
        if ($f['days_on_market'] >= 35 && $f['offers_ever'] === 0) {
            $reasons[] = "Your home has been on the market {$f['days_on_market']} days without an offer.";
            if ($sold !== null) {
                $reasons[] = $sold;
            }
            $reasons[] = 'A local agent can review your price and campaign, run an open home or negotiate for you, for a fixed fee through Get Help.';

            return ['get_help', 'It\'s time to get some help', $reasons];
        }
        $tooHigh = $opinions >= 3 && $f['price_too_high'] / $opinions >= 0.5;
        $lowOffers = $f['offers_ever'] >= 2 && $f['offers_under_guide'] === $f['offers_ever'];
        $lookersNotAskers = $f['days_on_market'] >= 14 && $benchViews !== null && $benchEnquiries !== null && $benchEnquiries > 0
            && $f['views_week'] >= 0.8 * $benchViews && $f['enquiries_week'] < 0.5 * $benchEnquiries;
        if ($tooHigh || $lowOffers || $lookersNotAskers) {
            if ($tooHigh) {
                $reasons[] = "{$f['price_too_high']} of the {$opinions} people who gave feedback said the price seems too high.";
            }
            if ($lowOffers) {
                $reasons[] = "All {$f['offers_ever']} offers so far were more than 10% under the bottom of your price guide.";
            }
            if ($lookersNotAskers) {
                $reasons[] = "People are looking ({$f['views_week']} views last week) but few are asking ({$f['enquiries_week']} enquiries, against about ".round((float) $benchEnquiries, 1).' for similar homes).';
            }
            if ($sold !== null) {
                $reasons[] = $sold;
            }
            $reasons[] = 'Only you decide your price. If you change your price guide, it must be a price you would accept (Australia\'s underquoting rules).';

            return ['review_price', 'Buyers are telling you something about the price', $reasons];
        }
        $lowViews = $benchViews !== null && $f['days_on_market'] >= 7 && $f['views_week'] < 0.5 * $benchViews;
        $lowScore = $f['listing_score'] !== null && $f['listing_score'] < 70;
        if ($lowViews || $lowScore) {
            if ($lowViews && ($line = $compare('views', $f['views_week'], $benchViews)) !== null) {
                $reasons[] = $line;
            }
            if ($lowScore) {
                $reasons[] = "Your Listing Score is {$f['listing_score']} of 100. Better photos and a clearer headline usually lift views.";
            }
            $reasons[] = 'Put your best photo first: the front or the living area in good light. Then check the headline says what\'s special.';

            return ['refresh_listing', 'Refresh your listing to get more people looking', $reasons];
        }
        $busy = $f['enquiries_week'] >= max(3, (int) ceil((float) ($benchEnquiries ?? 0)));
        if ($listing->status === ListingStatus::Active && ($f['inspections_upcoming'] === 0 || ($busy && $f['bookings_upcoming'] < 3))) {
            $reasons[] = $f['inspections_upcoming'] === 0 ? 'You have no open homes booked. Most buyers want to see a home before they offer.' : "{$f['enquiries_week']} enquiries last week but only {$f['bookings_upcoming']} people booked to inspect.";
            $reasons[] = 'Add an open home this weekend, and offer private inspections to the people who asked.';

            return ['add_inspections', 'Add inspection times', $reasons];
        }
        if (($line = $compare('enquiries', $f['enquiries_week'], $benchEnquiries)) !== null) {
            $reasons[] = $line;
        }
        $reasons[] = $f['attendees'] > 0 ? "{$f['attendees']} people have inspected so far. Follow up the keen ones within a day of each open home." : 'Your campaign is on track. Keep answering enquiries quickly.';

        return ['hold', 'You\'re on track: hold steady this week', $reasons];
    }

    /** @return Builder<Listing> */
    private function liveListings()
    {
        return Listing::acrossAgencies()->where('listing_type', ListingType::Sale->value)->whereIn('status', self::LIVE);
    }

    /** @param  Collection<int, int>|Collection<int, float>|Collection<int, int|float>  $values */
    private function median(Collection $values): ?float
    {
        $sorted = $values->sort()->values();
        $n = $sorted->count();
        if ($n === 0) {
            return null;
        }

        return $n % 2 === 1 ? (float) $sorted[intdiv($n, 2)] : ($sorted[$n / 2 - 1] + $sorted[$n / 2]) / 2;
    }
}
