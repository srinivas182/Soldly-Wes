<?php

namespace App\Domain\Api;

use App\Domain\Api\Models\ApiClient;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Sre\SreMemberships;
use App\Domain\Storefront\Models\Storefront;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Listings as partners see them: exactly what buyers can see on the listing page, never seller
 * details, never a hidden street address, and sold prices only where the seller agreed to show
 * them and the partner has the listings:sold scope.
 */
class ApiListings
{
    public function __construct(private readonly PublicListings $public) {}

    /**
     * Listings this partner may see (any status; callers filter).
     *
     * @return Builder<Listing>
     */
    public function scope(ApiClient $client): Builder
    {
        $query = Listing::acrossAgencies();
        if ($client->agency_id !== null) {
            // An agent's own connection (Sprint 63.1) covers only the listings that agent leads.
            return $query->where('agency_id', $client->agency_id)
                ->when($client->user_id !== null, fn (Builder $q) => $q->where('lead_agent_id', $client->user_id));
        }
        // Platform partners see the agencies (and private sellers) that linked their account.
        $agencies = DB::table('api_client_grants')->where('api_client_id', $client->id)->whereNotNull('agency_id')->pluck('agency_id');
        $sellers = DB::table('api_client_grants')->where('api_client_id', $client->id)->whereNotNull('user_id')->pluck('user_id');

        // An agent's own SRE account (Sprint 31.3) covers the agency listings they lead; Soldly-paid
        // SRE packages (Sprint 31.2) go to socialrealestate.ai without anyone's account.
        $soldlyPaid = SreMemberships::apiClient()?->id === $client->id
            ? SellerPackage::query()->whereNull('storefront_id')->where('includes_sre', true)->pluck('id')
            : collect();

        return $query->where(fn (Builder $q) => $q->whereIn('agency_id', $agencies)->orWhereIn('seller_id', $sellers)
            ->orWhere(fn (Builder $led) => $led->whereNotNull('agency_id')->whereIn('lead_agent_id', $sellers))
            ->orWhereIn('seller_package_id', $soldlyPaid));
    }

    /**
     * @param  list<string>  $scopes
     * @return array<string, mixed>
     */
    public function present(Listing $listing, array $scopes): array
    {
        $visible = in_array($listing->status, PublicListings::VISIBLE, true);
        $base = [
            'id' => $listing->public_id,
            'status' => $listing->status->value,
            'updated_at' => $listing->updated_at?->toIso8601String(),
        ];
        if (! $visible) {
            return $base; // withdrawn or off the market: the status is all partners need
        }

        $page = $this->public->page($listing);
        $storefront = $listing->agency_id !== null ? Storefront::query()->where('agency_id', $listing->agency_id)->first() : Storefront::query()->where('is_house', true)->first();
        $absolute = fn (string $path): string => $storefront !== null ? $storefront->url($path) : $path;
        $hiddenPrice = ! $listing->show_price || $listing->price_mode === 'hidden';
        $soldShown = $listing->status === ListingStatus::Sold && $listing->sold_price_disclosed && in_array('listings:sold', $scopes, true);

        return [
            ...$base,
            'url' => $absolute((string) $page['url']),
            'listing_type' => $listing->listing_type->value,
            'category' => $listing->category->value,
            'property_type' => $listing->property_type,
            'property_type_label' => $page['type'],
            'headline' => $listing->headline,
            'description' => $listing->description,
            'price' => [
                'display' => $page['price'],
                'from' => $hiddenPrice || $listing->status === ListingStatus::Sold ? null : $listing->price_min,
                'to' => $hiddenPrice || $listing->status === ListingStatus::Sold ? null : $listing->price_max,
                'rent_per_week' => $listing->rent_per_week,
                'sale_method' => $listing->sale_method?->value,
                'auction_at' => $page['auction_at'],
                'sold_price' => $soldShown ? $listing->sold_price : null,
                'sold_at' => in_array($listing->status, [ListingStatus::Sold, ListingStatus::Leased], true) ? $listing->sold_at?->toDateString() : null,
            ],
            'address' => [
                'display' => $listing->displayAddress(),
                'street_shown' => $listing->display_street_address,
                'unit_number' => $listing->display_street_address ? $listing->unit_number : null,
                'street_number' => $listing->display_street_address ? $listing->street_number : null,
                'street_name' => $listing->display_street_address ? $listing->street_name : null,
                'suburb' => $listing->suburb_name,
                'state' => $listing->state,
                'postcode' => $listing->postcode,
                'latitude' => $listing->display_street_address && $listing->latitude !== null ? (float) $listing->latitude : null,
                'longitude' => $listing->display_street_address && $listing->longitude !== null ? (float) $listing->longitude : null,
            ],
            'bedrooms' => $listing->bedrooms,
            'bathrooms' => $listing->bathrooms,
            'car_spaces' => $listing->car_spaces,
            'land_area' => $listing->land_area !== null ? ['value' => (float) $listing->land_area, 'unit' => $listing->land_area_unit ?? 'm2'] : null,
            'building_area' => $listing->building_area !== null ? ['value' => (float) $listing->building_area, 'unit' => $listing->building_area_unit ?? 'm2'] : null,
            'features' => array_column($page['features'], 'key'),
            // Sprint 71.1: each feature with its words and its heading, the same as socialrealestate.ai's groups.
            'feature_details' => array_map(fn (array $f) => ['code' => $f['key'], 'label' => $f['label'], 'group' => $f['group'], 'group_label' => $f['group_label']], $page['features']),
            'accessibility_details' => $page['accessibility_details'],
            'highlights' => $page['highlights'],
            'photos' => array_map(fn (array $p) => ['url' => $absolute($p['src']), 'alt' => $p['alt'], 'digitally_altered' => $p['altered']], $page['photos']),
            'floor_plans' => array_map(fn (array $p) => ['url' => $absolute($p['src']), 'pdf' => $p['pdf']], $page['floor_plans']),
            'video_url' => $page['video'],
            'virtual_tour_url' => $page['tour'],
            'documents_on_request' => $page['documents'],
            'listed_at' => $listing->listed_at?->toIso8601String(),
            'agency' => $listing->agency !== null ? ['name' => $listing->agency->name] : null,
            'private_sale' => $listing->seller_id !== null,
        ];
    }
}
