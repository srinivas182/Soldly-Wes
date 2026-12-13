<?php

namespace App\Domain\Marketing;

/**
 * Soldly's packages for private landlords (Sprint 30.8): bought for a property like the sale
 * packages, listed until leased. The super admin edits names, prices and features; Wes confirms
 * them before launch.
 */
final class LandlordPackages
{
    public const AUDIENCE = 'rental';

    /** @var list<array{slug: string, name: string, summary: string, price_cents: int, billing_note: string, features: list<string>, highlighted: bool, sort_order: int, channels: list<string>}> */
    public const DEFAULTS = [
        [
            'slug' => 'landlord-essentials',
            'name' => 'Lease Essentials',
            'summary' => 'Your rental on the big portals, with applications in one place.',
            'price_cents' => 19900,
            'billing_note' => 'Until leased',
            'features' => ['Listed on realestate.com.au, Domain and SoldSolo', 'Online rental applications', 'Inspection booking for renters', 'Choose your tenant in one place'],
            'highlighted' => false,
            'sort_order' => 60,
            'channels' => ['website', 'rea', 'domain'],
        ],
        [
            'slug' => 'landlord-plus',
            'name' => 'Lease Plus',
            'summary' => 'More reach and less work, from listing to the lease.',
            'price_cents' => 34900,
            'billing_note' => 'Until leased',
            'features' => ['Everything in Lease Essentials', 'Highlighted on the portals', 'AI Listing Studio writes your ad', 'Lease and bond steps for your state'],
            'highlighted' => true,
            'sort_order' => 70,
            'channels' => ['website', 'rea', 'domain'],
        ],
    ];
}
