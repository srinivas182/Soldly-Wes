<?php

namespace App\Domain\Site;

use App\Domain\Geo\PlaceQuery;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Sale\Results\SaleResults;
use App\Domain\Sale\Results\SaleReview;
use App\Domain\Storefront\Branding\StorefrontEditor;
use App\Domain\Storefront\Models\Storefront;
use Illuminate\Support\Str;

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
    public function for(array $sections, ?Storefront $storefront, bool $preview = false, ?AgentSite $agent = null): array
    {
        $types = array_unique(array_map(fn (array $s) => (string) $s['type'], array_filter($sections, fn (array $s) => ! ($s['hidden'] ?? false))));
        $data = [];
        // Sprint 33.2: on an agent's own site, homes, figures and reviews are theirs, and messages go to them.
        $owned = fn (Storefront $sf) => $this->listings->owned($sf)->when($agent !== null, fn ($q) => $q->where('lead_agent_id', $agent?->user_id));
        if ($agent !== null) {
            $data['contact_url'] = $agent->path().'/contact';
        }

        if (in_array('pricing', $types, true)) {
            $data['pricing'] = $storefront === null
                ? ['kind' => 'plans', 'items' => AgencyPlan::query()->purchasable()->ordered()->get()->map->toPublicArray()->values()->all()]
                : ['kind' => 'packages', 'items' => ! $storefront->offersPrivateSelling() ? [] : $storefront->sellerPackages()->packages()->active()->ordered()->get()->map(fn (SellerPackage $p) => $p->toPublicArray())->values()->all()];
        }
        if (in_array('results', $types, true)) {
            $data['results'] = $this->results->for($storefront === null || $storefront->is_house ? null : $storefront->agency_id);
        }
        if ($storefront !== null && (in_array('listings', $types, true) || in_array('featured_listing', $types, true))) {
            $data['listings'] = $owned($storefront)->with('photos')->published()->latest('listed_at')->limit(9)->get()
                ->map(fn (Listing $l) => $this->listings->card($l))->values()->all();
        }
        if ($storefront !== null && $agent === null && in_array('team', $types, true)) {
            $data['team'] = $this->editor->team($storefront, true);
        }
        // Sprint 30.7b: a template preview with no homes that have photos shows example homes, marked as examples.
        if ($preview && $storefront !== null && array_filter($data['listings'] ?? [], fn (array $l) => ($l['photo'] ?? null) !== null) === [] && (in_array('listings', $types, true) || in_array('featured_listing', $types, true))) {
            $data['listings'] = SampleListings::cards();
            $data['examples'] = true;
        }
        if ($storefront !== null && in_array('numbers', $types, true)) {
            $results = $this->results->for($storefront->is_house ? null : $storefront->agency_id);
            $reviews = SaleReview::query()->where('status', 'live')->whereNotNull('rating')
                ->when(! $storefront->is_house, fn ($q) => $q->where('agency_id', $storefront->agency_id))
                ->when($agent !== null, fn ($q) => $q->whereHas('listing', fn ($q) => $q->where('lead_agent_id', $agent?->user_id)));
            $count = (clone $reviews)->count();
            $data['numbers'] = [
                'for_sale' => $owned($storefront)->published()->count(),
                'sold' => $owned($storefront)->where('status', ListingStatus::Sold->value)->where('sold_at', '>=', now()->subYear())->count(),
                'median_days' => $results['ready'] ? ($results['median_days'] ?? null) : null,
                'rating' => $count > 0 ? round((float) (clone $reviews)->avg('rating'), 1) : null,
                'reviews' => $count,
            ];
            $n = $data['numbers'];
            $shown = ($n['for_sale'] > 0 ? 1 : 0) + ($n['sold'] > 0 ? 1 : 0) + ($n['median_days'] !== null ? 1 : 0) + ($n['rating'] !== null && $n['reviews'] > 0 ? 1 : 0);
            // A preview with too few real figures to judge the design shows example ones, marked as examples.
            if ($preview && $shown < 3) {
                $data['numbers'] = ['for_sale' => 24, 'sold' => 86, 'median_days' => 21, 'rating' => 4.9, 'reviews' => 132];
                $data['examples'] = true;
            }
        }

        // Sprint 30.5: verified reviews, and live numbers for each suburb profile.
        if (in_array('testimonials', $types, true)) {
            $data['testimonials'] = SaleReview::query()
                ->where('status', 'live')->whereNotNull('text')->where('text', '!=', '')
                ->when($storefront !== null && ! $storefront->is_house, fn ($q) => $q->where('agency_id', $storefront?->agency_id))
                ->when($agent !== null, fn ($q) => $q->whereHas('listing', fn ($q) => $q->where('lead_agent_id', $agent?->user_id)))
                ->latest('id')->limit(6)->get()
                ->map(fn (SaleReview $r) => [
                    'name' => Str::before(trim($r->name), ' ') ?: 'A client',
                    'role' => $r->role === 'buyer' ? 'Buyer' : 'Seller',
                    'rating' => $r->rating,
                    'text' => Str::limit((string) $r->text, 600),
                ])->values()->all();
            if ($preview && $data['testimonials'] === []) {
                $data['testimonials'] = SampleListings::reviews();
                $data['examples'] = true;
            }
        }
        if ($storefront !== null && in_array('suburb_profile', $types, true)) {
            $data['suburbs'] = [];
            foreach ($sections as $section) {
                if (($section['type'] ?? null) !== 'suburb_profile' || ($section['hidden'] ?? false)) {
                    continue;
                }
                $name = PlaceQuery::parse((string) ($section['data']['suburb'] ?? ''))['name'];
                if ($name === '') {
                    continue;
                }
                $inSuburb = fn () => $owned($storefront)->whereRaw('lower(suburb_name) = ?', [Str::lower($name)]);
                $data['suburbs'][(string) $section['id']] = [
                    'name' => $name,
                    'for_sale' => $inSuburb()->published()->count(),
                    'sold' => $inSuburb()->where('status', ListingStatus::Sold->value)->where('sold_at', '>=', now()->subYear())->count(),
                    'search_url' => '/properties?suburb='.rawurlencode($name),
                ];
            }
        }

        return $data;
    }
}
