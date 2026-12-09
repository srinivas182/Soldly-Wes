<?php

namespace App\Http\Controllers\Buyer;

use App\Domain\Buyer\BuyerSearches;
use App\Domain\Buyer\Matching\ListingMatcher;
use App\Domain\Buyer\Models\BuyerSearch;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\NearbySuburbs;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\SaleMethod;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Valuation\PropertyType;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Search homes" inside the buyer's account: the same filters as a saved search, results ranked by
 * how well they match, each with its reasons, and a button to save the search as an alert.
 */
class SearchController extends Controller
{
    private const LIMIT = 48;

    public function __invoke(Request $request, ListingMatcher $matcher, NearbySuburbs $nearby, PublicListings $listings): Response
    {
        $rules = BuyerSearches::rules();
        $rules['frequency'] = ['nullable'];
        $rules['suburb_ids'] = ['nullable', 'array', 'max:10'];
        $rules['max_price'] = ['nullable', 'integer', 'min:0', 'max:100000000']; // a lone top price is fine here
        $data = Validator::make($request->query(), $rules)->valid();
        $suburbs = Suburb::query()->whereIn('id', array_map('intval', (array) ($data['suburb_ids'] ?? [])))->get();

        $results = [];
        if ($suburbs->isNotEmpty()) {
            $search = new BuyerSearch([
                'property_types' => array_values((array) ($data['property_types'] ?? [])),
                'min_price' => $this->int($data['min_price'] ?? null),
                'max_price' => $this->int($data['max_price'] ?? null),
                'min_bedrooms' => $this->int($data['min_bedrooms'] ?? null),
                'min_bathrooms' => $this->int($data['min_bathrooms'] ?? null),
                'min_car_spaces' => $this->int($data['min_car_spaces'] ?? null),
                'min_land_m2' => $this->int($data['min_land_m2'] ?? null),
                'features' => array_values((array) ($data['features'] ?? [])),
                'keywords' => isset($data['keywords']) ? (string) $data['keywords'] : null,
                'sale_methods' => array_values((array) ($data['sale_methods'] ?? [])),
                'private_only' => filter_var($data['private_only'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'radius_km' => $this->int($data['radius_km'] ?? null),
            ]);
            $search->setRelation('suburbs', $suburbs);
            $search->setRelation('storefront', Storefront::query()->where('is_house', true)->first());

            $area = [];
            foreach ($suburbs as $suburb) {
                array_push($area, ...$nearby->ids($suburb, (float) ($search->radius_km ?: config('buyers.nearby_km', 5))));
            }
            $matcher->fresh();
            Listing::acrossAgencies()->with('photos')->where('status', ListingStatus::Active->value)->where('listing_type', ListingType::Sale->value)
                ->whereIn('suburb_id', array_unique($area))->latest('listed_at')->limit(500)->get()
                ->each(function (Listing $listing) use ($matcher, $search, $listings, &$results): void {
                    $match = $matcher->match($search, $listing);
                    if ($match !== null) {
                        $results[] = [...$listings->card($listing), 'score' => $match->score, 'strength' => ucfirst($match->strength()).' match', 'reasons' => array_slice($match->reasons, 0, 3), 'link' => $listings->absoluteUrl($listing)];
                    }
                });
            usort($results, fn ($a, $b) => $b['score'] <=> $a['score']);
        }

        return Inertia::render('areas/buyer/search', [
            'query' => [...$data, 'suburbs' => $suburbs->map(fn (Suburb $s) => ['id' => $s->id, 'label' => $s->label()])->values()],
            'results' => array_slice($results, 0, self::LIMIT),
            'total' => count($results),
            'options' => [
                'types' => array_map(fn (PropertyType $t) => ['value' => $t->value, 'label' => $t->label()], PropertyType::cases()),
                'sale_methods' => array_map(fn (SaleMethod $m) => ['value' => $m->value, 'label' => $m->label()], SaleMethod::cases()),
            ],
        ]);
    }

    private function int(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
