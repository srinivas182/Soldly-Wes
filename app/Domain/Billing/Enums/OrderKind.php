<?php

namespace App\Domain\Billing\Enums;

enum OrderKind: string
{
    /** A seller's package (and add-ons) on a storefront. */
    case SellerPackage = 'seller_package';
    /** An agency's plan payment, from a Stripe subscription invoice. */
    case Subscription = 'subscription';
}
