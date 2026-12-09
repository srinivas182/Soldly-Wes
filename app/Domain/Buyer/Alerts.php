<?php

namespace App\Domain\Buyer;

use App\Domain\Buyer\Matching\ListingMatcher;
use App\Domain\Buyer\Models\AlertDelivery;
use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Buyer\Models\SavedHome;
use App\Domain\Buyer\Notifications\KeepSearchPrompt;
use App\Domain\Buyer\Notifications\NewHomesAlert;
use App\Domain\Buyer\Notifications\SavedHomeChanged;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Buyer alerts. A listing going live (new, or back on the market) is matched against every live
 * saved search: instant searches are emailed (and pushed) within minutes, daily and weekly ones
 * wait for their digest. Each search hears about each home once. Saved homes tell the buyer when
 * the price changes, an inspection is added, or the home goes under offer, sells or comes back.
 *
 * A buyer who stopped all emails gets nothing; a search set to "off" gets nothing.
 */
class Alerts
{
    public function __construct(private readonly ListingMatcher $matcher, private readonly PublicListings $listings) {}

    /** A listing went live: alert every matching search that has not heard about it. */
    public function listingLive(Listing $listing): int
    {
        if ($listing->status !== ListingStatus::Active) {
            return 0;
        }
        $sent = 0;
        foreach ($this->matcher->fresh()->matchAll($listing, $this->matcher->candidates($listing)) as ['search' => $search, 'match' => $match]) {
            if ($search->frequency === 'off') {
                continue;
            }
            $inserted = DB::table('alert_deliveries')->insertOrIgnore([
                'user_id' => $search->user_id,
                'buyer_search_id' => $search->id,
                'listing_id' => $listing->id,
                'kind' => 'match',
                'score' => $match->score,
                'reasons' => json_encode($match->reasons),
                'channel' => $search->frequency,
                'token' => Str::random(32),
                'created_at' => now(),
            ]);
            if ($inserted === 0 || $search->frequency !== 'instant') {
                continue;
            }
            $delivery = AlertDelivery::query()->where('buyer_search_id', $search->id)->where('listing_id', $listing->id)->firstOrFail();
            $search->user->notify(new NewHomesAlert($search, [$delivery->id], 'instant'));
            $delivery->forceFill(['sent_at' => now()])->save();
            $search->forceFill(['last_sent_at' => now()])->save();
            $sent++;
        }

        return $sent;
    }

    /**
     * A saved home changed. $what is 'price', 'inspection' or 'status'.
     */
    public function savedHomeChanged(Listing $listing, string $what): int
    {
        $price = $this->listings->price($listing);
        $status = $listing->status->value;
        $sent = 0;

        SavedHome::query()->where('listing_id', $listing->id)->with('user')->each(function (SavedHome $saved) use ($listing, $what, $price, $status, &$sent): void {
            $summary = match ($what) {
                'price' => $saved->last_price !== null && $saved->last_price !== $price ? "the price is now {$price} (was {$saved->last_price})" : null,
                'inspection' => 'a new inspection time was added',
                'status' => $saved->last_status !== $status ? match ($listing->status) {
                    ListingStatus::UnderOffer => 'it is now under offer',
                    ListingStatus::Sold => 'it has sold',
                    ListingStatus::Active => 'it is back on the market',
                    ListingStatus::Withdrawn, ListingStatus::OffMarket => 'it has been taken off the market',
                    default => null,
                } : null,
                default => null,
            };
            $saved->forceFill(['last_price' => $price, 'last_status' => $status] + ($summary !== null ? ['last_change' => ucfirst($summary), 'last_change_at' => now()] : []))->save();

            if ($summary === null || ! $saved->notify || $this->emailsStopped($saved->user_id)) {
                return;
            }
            $delivery = AlertDelivery::query()->create([
                'user_id' => $saved->user_id,
                'saved_home_id' => $saved->id,
                'listing_id' => $listing->id,
                'kind' => $what,
                'summary' => ucfirst($summary),
                'channel' => 'instant',
                'token' => Str::random(32),
                'sent_at' => now(),
            ]);
            $saved->user->notify(new SavedHomeChanged($delivery));
            $sent++;
        });

        return $sent;
    }

    /** Sends the daily or weekly digests: one email per search, strongest match first. */
    public function digest(string $frequency): int
    {
        $limit = (int) config('buyers.alerts.digest_limit', 20);
        $emails = 0;

        $searchIds = AlertDelivery::query()->whereNull('sent_at')->where('kind', 'match')->where('channel', $frequency)->distinct()->pluck('buyer_search_id');
        foreach ($searchIds as $searchId) {
            $search = BuyerSearch::query()->with(['user', 'storefront', 'suburbs'])->whereKey((int) $searchId)->first();
            $pending = AlertDelivery::query()->whereNull('sent_at')->where('buyer_search_id', $searchId)->where('channel', $frequency)
                ->whereHas('listing', fn ($q) => $q->withoutGlobalScopes()->where('status', ListingStatus::Active->value))
                ->orderByDesc('score')->orderBy('id')->get();
            // Homes that sold or went off the market before the digest are dropped quietly.
            AlertDelivery::query()->whereNull('sent_at')->where('buyer_search_id', $searchId)->where('channel', $frequency)
                ->whereNotIn('id', $pending->pluck('id'))->update(['sent_at' => now(), 'channel' => 'skipped']);

            if ($search === null || ! $search->isLive() || $search->frequency !== $frequency || $pending->isEmpty() || $this->emailsStopped($search->user_id)) {
                AlertDelivery::query()->whereIn('id', $pending->pluck('id'))->update(['sent_at' => now(), 'channel' => 'skipped']);

                continue;
            }
            $shown = $pending->take($limit);
            $search->user->notify(new NewHomesAlert($search, array_values($shown->pluck('id')->map(fn ($id) => (int) $id)->all()), $frequency, max(0, $pending->count() - $limit)));
            AlertDelivery::query()->whereIn('id', $pending->pluck('id'))->update(['sent_at' => now()]);
            $search->forceFill(['last_sent_at' => now()])->save();
            $emails++;
        }

        return $emails;
    }

    /**
     * Searches nobody has opened for a year ask whether to keep going; with no answer within the
     * grace period they stop.
     *
     * @return array{asked: int, stopped: int}
     */
    public function hygiene(): array
    {
        $cutoff = now()->subMonths((int) config('buyers.alerts.keep_months', 12));
        $grace = now()->subDays((int) config('buyers.alerts.keep_grace_days', 30));
        $asked = 0;
        $stopped = 0;

        BuyerSearch::query()->live()->whereNull('keep_asked_at')
            ->whereRaw('coalesce(last_opened_at, confirmed_at) < ?', [$cutoff])
            ->with(['user', 'storefront', 'suburbs'])
            ->each(function (BuyerSearch $search) use (&$asked): void {
                $search->forceFill(['keep_asked_at' => now()])->save();
                $search->user->notify(new KeepSearchPrompt($search));
                $asked++;
            });

        BuyerSearch::query()->live()->whereNotNull('keep_asked_at')->where('keep_asked_at', '<', $grace)
            ->whereRaw('coalesce(last_opened_at, confirmed_at) < keep_asked_at')
            ->each(function (BuyerSearch $search) use (&$stopped): void {
                $search->forceFill(['stopped_at' => now()])->save();
                $stopped++;
            });

        return ['asked' => $asked, 'stopped' => $stopped];
    }

    /** A buyer opened an alert or its page: the search is clearly still wanted. */
    public function opened(BuyerSearch $search): void
    {
        $search->forceFill(['last_opened_at' => now(), 'keep_asked_at' => null])->save();
    }

    private function emailsStopped(int $userId): bool
    {
        return DB::table('buyer_profiles')->where('user_id', $userId)->whereNotNull('emails_stopped_at')->exists();
    }
}
