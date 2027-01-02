<?php

namespace Database\Seeders;

use App\Domain\Marketing\LandlordPackages;
use App\Domain\Marketing\Models\SellerPackage;
use App\Support\Brand;
use Illuminate\Database\Seeder;

/**
 * SoldSolo's own seller packages (house storefront) from the approved landing page mockup. Prices are GST inclusive
 * and editable by the super admin; Wes confirms them before launch. Existing packages are
 * left alone so admin edits survive re-seeding.
 */
class SellerPackageSeeder extends Seeder
{
    public function run(): void
    {
        $packages = [
            [
                'slug' => 'free',
                'service_level' => 'diy', // the seller does the work (Sprint 15C.2; set here since 48.23)
                'name' => 'Free',
                'summary' => 'Price estimate, matched-buyer count and a draft listing.',
                'price_cents' => 0,
                'billing_note' => 'No card needed',
                'features' => ['Free price estimate', 'Buyers looking in your area', 'Draft listing you can finish any time'],
                'highlighted' => false,
                'sort_order' => 10,
            ],
            [
                'slug' => 'essentials',
                'service_level' => 'diy', // the seller does the work (Sprint 15C.2; set here since 48.23)
                'name' => 'Essentials',
                'summary' => 'Everything you need to sell it yourself.',
                'price_cents' => 69500,
                'billing_note' => 'Until sold',
                'features' => ['Listed on realestate.com.au, Domain and more', 'AI Listing Studio', 'Buyer assistant answers enquiries', 'Inspection booking'],
                'highlighted' => false,
                'sort_order' => 20,
            ],
            [
                'slug' => 'plus',
                'service_level' => 'diy', // the seller does the work (Sprint 15C.2; set here since 48.23)
                'includes_phone_line' => true, // the AI phone line (Sprint 16.2)
                'name' => 'Plus',
                'summary' => 'Look your best and handle offers with confidence.',
                'price_cents' => 129500,
                'billing_note' => 'Until sold',
                'features' => ['Everything in Essentials', 'Professional photos', 'For sale signboard', 'Online offers room', 'State compliance wizard'],
                'highlighted' => true,
                'sort_order' => 30,
            ],
            [
                'slug' => 'assisted',
                'includes_phone_line' => true, // the AI phone line (Sprint 16.2)
                'name' => 'Assisted',
                'summary' => 'A local agent helps at the moments that matter.',
                'price_cents' => 299500,
                'billing_note' => 'Until sold',
                'features' => ['Everything in Plus', 'A local agent hosts inspections', 'A local agent negotiates offers for you'],
                'highlighted' => false,
                'sort_order' => 40,
            ],
            // Add-ons: bought on top of any package, at checkout or later.
            [
                'slug' => 'photography',
                'name' => 'Professional photos',
                'summary' => 'A local photographer shoots up to 20 edited photos.',
                'price_cents' => 34900,
                'is_addon' => true,
                'billing_note' => 'One-off',
                'features' => ['Up to 20 edited photos', 'Twilight shot on request'],
                'highlighted' => false,
                'sort_order' => 110,
            ],
            [
                'slug' => 'floor-plan',
                'name' => 'Floor plan',
                'summary' => 'A measured 2D floor plan for your listing.',
                'price_cents' => 14900,
                'is_addon' => true,
                'billing_note' => 'One-off',
                'features' => ['Measured on site', '2D plan with room sizes'],
                'highlighted' => false,
                'sort_order' => 120,
            ],
            [
                'slug' => 'signboard',
                'name' => 'For sale signboard',
                'summary' => 'A printed signboard installed at your property.',
                'price_cents' => 19900,
                'is_addon' => true,
                'billing_note' => 'One-off',
                'features' => ['Printed with your photos and contact', 'Installed and removed for you'],
                'highlighted' => false,
                'sort_order' => 130,
            ],
            [
                'slug' => 'e-signing',
                'name' => 'Electronic signing',
                'summary' => 'Sign the contract and disclosure on your phone, with a signing certificate.',
                'price_cents' => 4900,
                'is_addon' => true,
                'billing_note' => 'One-off, for this sale',
                'features' => ['Contract and disclosure signed on a phone', 'Signing certificate and sealed PDF'],
                'highlighted' => false,
                'sort_order' => 140,
            ],
            [
                // Priced by state at checkout (Sprint 17.1, settings contracts.prices_cents).
                'slug' => 'contract',
                'name' => 'Contract of sale, prepared for you',
                'summary' => 'A partner conveyancer prepares your contract and vendor documents for your state, and puts them in your vault.',
                'price_cents' => 66000,
                'is_addon' => true,
                'billing_note' => 'One-off, fixed price for your state',
                'features' => ['Prepared by a licensed conveyancer', 'Ready in about 5 business days', 'Your listing goes live when it is in'],
                'highlighted' => false,
                'sort_order' => 150,
            ],
            [
                // Sprint 71.11: more minutes and texts for the private number when the month runs out (also added by migration).
                'slug' => 'number-top-up',
                'name' => 'More calls and texts',
                'summary' => '30 more call minutes and 50 more texts on your private number, for the rest of this month.',
                'price_cents' => 1500,
                'is_addon' => true,
                'billing_note' => 'This month',
                'features' => ['30 more call minutes', '50 more texts', 'For your private number, this month'],
                'highlighted' => false,
                'sort_order' => 160,
                'line_minutes_month' => 30,
                'line_texts_month' => 50,
            ],
            [
                // Sprint 73.3: a number of the listing's own, instead of the shared number with a code (also added by migration).
                'slug' => 'own-number',
                'name' => 'Your own phone number',
                'summary' => 'A mobile number just for your listing, so buyers call and text without a code.',
                'price_cents' => 2900,
                'is_addon' => true,
                'billing_note' => 'Until your home is sold',
                'features' => ['A mobile number just for your listing', 'No code for buyers to key in', 'Calls and texts from the same number'],
                'highlighted' => false,
                'sort_order' => 165,
            ],
        ];

        foreach ($packages as $package) {
            // Where each package is published (Sprint 30.2): free is website only, paid ones reach the portals.
            if (! ($package['is_addon'] ?? false)) {
                $package['channels'] = $package['price_cents'] > 0 ? ['website', 'rea', 'domain'] : ['website'];
            }
            SellerPackage::query()->firstOrCreate(['storefront_id' => null, 'slug' => $package['slug']], $package);
        }
        // Packages for private landlords (Sprint 30.8).
        foreach (Brand::deep(LandlordPackages::DEFAULTS) as $package) {
            SellerPackage::query()->firstOrCreate(['storefront_id' => null, 'slug' => $package['slug']], [...$package, 'audience' => LandlordPackages::AUDIENCE, 'service_level' => 'diy']);
        }
    }
}
