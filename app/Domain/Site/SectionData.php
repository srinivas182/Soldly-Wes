<?php

namespace App\Domain\Site;

use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Sale\Results\SaleResults;
use App\Domain\Storefront\Branding\StorefrontEditor;
use App\Domain\Storefront\Models\Storefront;

/**
 * Live figures for builder sections (Sprint 19.4): real plans and packages, verified results,
 * the latest listings and the team. Worked out when the page is shown, never stored in it.
 */
class SectionData
{
    public function __construct(
        private readonly PublicListings $listings,
        private readonly SaleResults $results,
        private readonly StorefrontEditor $editor,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $sections
     * @return array<string, mixed> keyed by what the sections need
     */
    public function for(array $sections, ?Storefront $storefront): array
    {
        $types = array_unique(array_map(fn (array $s) => (string) $s['type'], array_filter($sections, fn (array $s) => ! ($s['hidden'] ?? false))));
        $data = [];

        if (in_array('pricing', $types, true)) {
            $data['pricing'] = $storefront === null
                ? ['kind' => 'plans', 'items' => AgencyPlan::query()->active()->ordered()->get()->map->toPublicArray()->values()->all()]
                : ['kind' => 'packages', 'items' => ! $storefront->offersPrivateSelling() ? [] : $storefront->sellerPackages()->packages()->active()->ordered()->get()->map(fn (SellerPackage $p) => $p->toPublicArray())->values()->all()];
        }
        if (in_array('results', $types, true)) {
            $data['results'] = $this->results->for($storefront === null || $storefront->is_house ? null : $storefront->agency_id);
        }
        if ($storefront !== null && in_array('listings', $types, true)) {
            $data['listings'] = $this->listings->owned($storefront)->with('photos')->published()->latest('listed_at')->limit(9)->get()
                ->map(fn (Listing $l) => $this->listings->card($l))->values()->all();
        }
        if ($storefront !== null && in_array('team', $types, true)) {
            $data['team'] = $this->editor->team($storefront, true);
        }

        return $data;
    }
}
