<?php

namespace App\Domain\Storefront;

use App\Domain\Compliance\Contracts\ContractBundles;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Voice\PrivateLines;

/**
 * SoldSolo's own packages and add-ons serve as templates: a new agency storefront starts with an
 * editable copy, so it can take sellers within minutes.
 */
class PackageTemplates
{
    /** Copy any template the storefront does not have yet. Returns how many were added. */
    public function copyTo(Storefront $storefront): int
    {
        if ($storefront->is_house) {
            return 0;
        }

        $existing = $storefront->ownPackages()->pluck('slug')->all();
        $added = 0;

        // Landlord packages (Sprint 30.8) are Soldly's own; agencies list rentals from Listing Studio.
        SellerPackage::query()->whereNull('storefront_id')->active()->where('audience', 'sale')->ordered()->get()
            // The contract bundle is SoldSolo's own partner service (Sprint 17.1), not a template for agencies.
            // Nor are more calls and texts (Sprint 71.11) or an own number (Sprint 73.3): private numbers are HQ's own.
            ->reject(fn (SellerPackage $template) => in_array($template->slug, $existing, true) || in_array($template->slug, [ContractBundles::SLUG, PrivateLines::TOP_UP, PrivateLines::OWN_NUMBER], true))
            ->each(function (SellerPackage $template) use ($storefront, &$added): void {
                $copy = $template->replicate(['storefront_id']);
                $copy->storefront_id = $storefront->id;
                $copy->save();
                $added++;
            });

        return $added;
    }
}
