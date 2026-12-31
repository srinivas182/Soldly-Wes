<?php

namespace App\Domain\Billing\Enums;

enum OrderKind: string
{
    /** A seller's package (and add-ons) on a storefront. */
    case SellerPackage = 'seller_package';
    /** An agency's plan payment, from a Stripe subscription invoice. */
    case Subscription = 'subscription';
    /** An agency paying Soldly for website work: a quoted change or an add-on (Sprint 30.4). */
    case WebsiteWork = 'website_work';

    /** A fee on sale from an agency package, payable to the agency (Sprint 15C.4). */
    case SuccessFee = 'success_fee';

    /** A private seller paying for extra portals HQ priced at approval (Sprint 71.3). */
    case ExtraPortals = 'extra_portals';
}
