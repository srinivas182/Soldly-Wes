<?php

namespace Database\Seeders;

use App\Domain\Marketing\Models\SellerPackage;
use Illuminate\Database\Seeder;

/**
 * Soldly's own seller packages (house storefront) from the approved landing page mockup. Prices are GST inclusive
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
                'name' => 'Assisted',
                'summary' => 'A local agent helps at the moments that matter.',
                'price_cents' => 299500,
                'billing_note' => 'Until sold',
                'features' => ['Everything in Plus', 'A local agent hosts inspections', 'A local agent negotiates offers for you'],
                'highlighted' => false,
                'sort_order' => 40,
            ],
        ];

        foreach ($packages as $package) {
            SellerPackage::query()->firstOrCreate(['storefront_id' => null, 'slug' => $package['slug']], $package);
        }
    }
}
