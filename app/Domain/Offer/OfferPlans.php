<?php

namespace App\Domain\Offer;

use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Listing\Models\Listing;

/**
 * Who gets the full offers room (compare, counter, best and final, transparency, vendor access, the
 * register, ID and finance badges): Plus and Assisted sellers, Pro and Network agencies. Everyone
 * else still receives offers, as structured messages in the inbox.
 */
class OfferPlans
{
    public function hasRoom(Listing $listing): bool
    {
        if ($listing->agency_id !== null) {
            $subscription = AgencySubscription::query()->with('plan')->where('agency_id', $listing->agency_id)->first();
            $live = $subscription !== null && in_array($subscription->status, [SubscriptionStatus::Trialing, SubscriptionStatus::Active, SubscriptionStatus::PastDue], true);

            return $live && in_array($subscription->plan->slug, (array) config('offers.room.agency_plans'), true);
        }

        return in_array($listing->package?->slug, (array) config('offers.room.seller_packages'), true);
    }
}
