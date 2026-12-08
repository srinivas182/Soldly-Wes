<?php

namespace App\Domain\Billing;

use App\Domain\Billing\Enums\OrderKind;
use App\Domain\Billing\Models\Order;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Storefront\Models\Storefront;

/**
 * Whether a seller order is refundable under its storefront's policy. The default is a full
 * refund until the listing is approved and none after; each storefront can change it.
 */
class RefundPolicy
{
    public const POLICIES = [
        'until_approved' => 'Full refund until the listing is approved',
        'any_time' => 'Refund any time before the home sells',
        'none' => 'No refunds once paid',
    ];

    public function allows(Order $order): bool
    {
        if ($order->kind !== OrderKind::SellerPackage || $order->refundableCents() <= 0) {
            return false;
        }

        $policy = $order->storefront_id !== null ? Storefront::query()->whereKey($order->storefront_id)->value('refund_policy') : 'until_approved';
        $status = $order->listing?->status;

        return match ($policy) {
            'none' => false,
            'any_time' => ! in_array($status, [ListingStatus::Sold, ListingStatus::Leased], true),
            default => $status === null || in_array($status, [ListingStatus::Draft, ListingStatus::PendingApproval], true),
        };
    }
}
