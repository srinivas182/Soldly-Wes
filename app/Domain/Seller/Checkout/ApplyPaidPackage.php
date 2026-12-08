<?php

namespace App\Domain\Seller\Checkout;

use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Events\OrderPaid;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;

/** When a seller's order is paid, the listing moves onto the package bought. */
class ApplyPaidPackage
{
    public function __construct(private readonly AuditLogger $audit) {}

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
    }
}
