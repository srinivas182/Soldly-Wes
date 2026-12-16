<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Cells\ListingIndex;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\MainSiteListings;
use App\Domain\Listing\Studio\ListingSchema;
use App\Domain\Marketing\Seo\Seo;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Buy, Rent and Sold on the Soldly main site (Sprint 29.1): every participating agency's and
 * private seller's homes in one search.
 */
class MainSearchController extends Controller
{
    private const TITLES = [
        'buy' => ['Homes for sale', 'Homes for sale across Australia, from local agencies and private sellers, in one search.'],
        'rent' => ['Homes for rent', 'Homes for rent from local agencies and private landlords, in one search.'],
        'sold' => ['Recently sold', 'Homes recently sold by local agencies and private sellers.'],
    ];

    public function __construct(private readonly MainSiteListings $listings) {}

    public function buy(Request $request, Seo $seo): Response
    {
        return $this->search($request, $seo, 'buy');
    }

    public function rent(Request $request, Seo $seo): Response
    {
        return $this->search($request, $seo, 'rent');
    }

    public function sold(Request $request, Seo $seo): Response
    {
        return $this->search($request, $seo, 'sold');
    }

    private function search(Request $request, Seo $seo, string $mode): Response
    {
        $filters = $request->validate([
            'suburb' => ['nullable', 'string', 'max:60'],
            'min' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'max' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'beds' => ['nullable', 'integer', 'min:0', 'max:10'],
            'property_type' => ['nullable', 'string', 'max:40'],
            'seller' => ['nullable', 'in:private,agency'],
        ]);
        $filters['type'] = $mode === 'rent' ? 'rent' : 'buy';
        $filters['sold'] = $mode === 'sold';

        $storefronts = $this->listings->storefronts();
        // Sprint 49.5: with several cells, every cell's listings come from the platform-wide index.
        if (ListingIndex::enabled()) {
            $page = app(ListingIndex::class)->search($filters, max(1, $request->integer('page', 1)));
            $cards = array_values($page->items());
        } else {
            $page = $this->listings->search($filters, $storefronts);
            $cards = array_map(fn (Listing $l) => $this->listings->card($l, $storefronts), array_values($page->items()));
        }

        [$title, $description] = self::TITLES[$mode];
        $filtered = collect($filters)->except(['type', 'sold'])->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
        $seo->set([
            'title' => $title,
            'description' => $description,
            'indexable' => ! $filtered && $request->integer('page', 1) === 1,
            'canonical' => '/'.$mode,
        ]);

        return Inertia::render('platform/search', [
            'mode' => $mode,
            'title' => $title,
            'filters' => array_intersect_key($filters, array_flip(['suburb', 'min', 'max', 'beds', 'property_type', 'seller'])),
            'results' => [
                'data' => $cards,
                'total' => $page->total(),
                'current' => $page->currentPage(),
                'last' => $page->lastPage(),
                'prev' => $page->previousPageUrl(),
                'next' => $page->nextPageUrl(),
            ],
            'propertyTypes' => ListingSchema::TYPES['residential'],
            // Alerts on SoldSolo's own storefront cover every home (Sprint 29.2).
            'alertsUrl' => $mode === 'buy' && ($house = $storefronts->get(0)) !== null ? $house->url('/buyer-alerts') : null,
        ]);
    }
}
