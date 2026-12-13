<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\MainSiteListings;
use App\Domain\Marketing\Models\SellerPackage;
use App\Domain\Marketing\Seo\Seo;
use App\Domain\Storefront\Models\Storefront;
use App\Http\Controllers\Controller;
use App\Support\Brand;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The main site's home page (Sprint 29.2): one search for every home, the three ways to sell
 * side by side, and the latest homes from agencies and private sellers.
 */
class MainHomeController extends Controller
{
    public function __invoke(Seo $seo, MainSiteListings $listings): Response
    {
        $name = (string) config('soldly.brand.name', Brand::name());
        $seo->set([
            'title' => 'Homes for sale and rent, and every way to sell',
            'description' => "Search homes from local agencies and private sellers in one place. Sell your way with {$name}: privately, with an agent's help, or with an agent.",
            'indexable' => true,
            'canonical' => '/',
        ])->addSchema([
            '@type' => 'WebSite',
            'name' => $name,
            'url' => $seo->url('/'),
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => ['@type' => 'EntryPoint', 'urlTemplate' => $seo->url('/buy').'?suburb={suburb}'],
                'query-input' => 'required name=suburb',
            ],
        ]);

        $storefronts = $listings->storefronts();
        $latest = $listings->search(['type' => 'buy'], $storefronts);
        $house = $storefronts->get(0);

        return Inertia::render('platform/main-home', [
            'latest' => array_map(fn (Listing $l) => $listings->card($l, $storefronts), array_slice(array_values($latest->items()), 0, 6)),
            'totalForSale' => $latest->total(),
            'privateFrom' => $this->cheapestPackage($house),
            'houseUrl' => $house?->url() ?? rtrim((string) config('app.url'), '/'),
        ]);
    }

    /** The lowest paid private-seller package on SoldSolo's own storefront, in dollars. */
    private function cheapestPackage(?Storefront $house): ?int
    {
        $cents = SellerPackage::query()->active()->packages()->where('price_cents', '>', 0)
            ->where(fn (Builder $q) => $house !== null ? $q->whereNull('storefront_id')->orWhere('storefront_id', $house->id) : $q->whereNull('storefront_id'))
            ->min('price_cents');

        return is_numeric($cents) ? intdiv((int) $cents, 100) : null;
    }
}
