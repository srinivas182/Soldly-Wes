<?php

namespace App\Domain\Seller\Checkout;

use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Events\OrderPaid;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Review\ListingApprovals;
use App\Domain\Listing\Review\ListingChecks;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Sre\SreFeed;

/**
 * When a seller's order is paid, the listing moves onto the package bought and, the first time, into
 * the approval queue, but only once every required detail is in. An unfinished listing stays a draft
 * the seller can finish and submit, rather than being locked while it waits (Sprint 26.2).
 */
class ApplyPaidPackage
{
    public function __construct(private readonly AuditLogger $audit, private readonly ListingApprovals $approvals, private readonly ListingChecks $checks) {}

    public function handle(OrderPaid $event): void
    {
        $order = $event->order->loadMissing('items');
        if ($order->kind !== OrderKind::SellerPackage || $order->listing_id === null) {
            return;
        }

        $package = $order->items->firstWhere('is_addon', false);
        $listing = Listing::acrossAgencies()->find($order->listing_id);
        if ($listing === null || $package?->seller_package_id === null) {
            return;
        }

        $old = $listing->seller_package_id;
        $listing->forceFill(['seller_package_id' => $package->seller_package_id, 'package_paid_at' => now()])->saveQuietly();
        $this->audit->log('listing.package_changed', $listing, ['seller_package_id' => $old], ['seller_package_id' => $package->seller_package_id, 'order' => $order->public_id]);
        SreFeed::sync($listing); // SRE follows the package bought (Sprint 31.2)

        // A newly paid, finished listing goes straight into the approval queue.
        if ($old === null && $listing->status === ListingStatus::Draft && $this->checks->stillNeeded($listing) === []) {
            $this->approvals->submit($listing, $order->user);
        }
    }
}
