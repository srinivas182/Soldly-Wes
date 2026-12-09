<?php

namespace App\Domain\Esign;

use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Billing\Enums\OrderStatus;
use App\Domain\Listing\Models\Listing;
use Illuminate\Support\Facades\DB;

/**
 * Who can send documents for signing (Sprint 8 decision 5): agencies on any live plan (Starter pays
 * for each document, Pro and Network have a monthly allowance), Plus and Assisted sellers, and other
 * sellers who buy the e-signing add-on.
 */
class EsignPlans
{
    public function allowed(Listing $listing): bool
    {
        if ($listing->seller_id === null && $listing->agency_id !== null) {
            $status = AgencySubscription::query()->where('agency_id', $listing->agency_id)->value('status');

            return in_array($status instanceof SubscriptionStatus ? $status : SubscriptionStatus::tryFrom((string) $status), [SubscriptionStatus::Trialing, SubscriptionStatus::Active, SubscriptionStatus::PastDue], true);
        }
        if (in_array($listing->package?->slug, (array) config('settings.esign.seller_packages'), true)) {
            return true;
        }

        return DB::table('orders')->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->join('seller_packages', 'seller_packages.id', '=', 'order_items.seller_package_id')
            ->where('orders.listing_id', $listing->id)->where('seller_packages.slug', 'e-signing')
            ->whereIn('orders.status', [OrderStatus::Paid->value, OrderStatus::Free->value, OrderStatus::PartlyRefunded->value])
            ->exists();
    }

    /** Where a seller without e-signing can add it. */
    public function upgradeUrl(Listing $listing): ?string
    {
        return $listing->seller_id !== null ? "/seller/listings/{$listing->public_id}/package" : null;
    }
}
