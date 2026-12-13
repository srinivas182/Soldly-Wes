<?php

namespace App\Http\Controllers\Results;

use App\Domain\Marketing\Seo\Seo;
use App\Domain\Sale\Results\SaleResults;
use App\Domain\Sale\Results\SaleReview;
use App\Domain\Storefront\CurrentStorefront;
use App\Http\Controllers\Controller;
use App\Support\Brand;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Published results on a storefront (Sprint 17.2): SoldSolo's private sales on the house storefront,
 * an agency's own sales on its storefront. Verified figures and reviews only.
 */
class ResultsController extends Controller
{
    public function __invoke(CurrentStorefront $current, SaleResults $results, Seo $seo): Response
    {
        $storefront = $current->get();
        abort_if($storefront === null, 404);
        $agencyId = $storefront->is_house ? null : $storefront->agency_id;
        $figures = $results->for($agencyId);
        $reviews = SaleReview::query()->with('listing')->where('status', 'live')
            ->when($agencyId === null, fn ($q) => $q->whereNull('agency_id'), fn ($q) => $q->where('agency_id', $agencyId))
            ->latest('submitted_at')->limit(30)->get();

        $name = $storefront->is_house ? Brand::name() : $storefront->name;
        $seo->set(['title' => "{$name} results", 'description' => $figures['ready']
            ? "Verified results from {$figures['count']} sales recorded with {$name} in the last 12 months."
            : "Verified results and reviews from sales recorded with {$name}.", 'indexable' => true, 'canonical' => '/results']);
        if ($figures['rating'] !== null) {
            $seo->addSchema(array_filter([
                '@type' => $storefront->is_house ? 'Organization' : 'RealEstateAgent',
                'name' => $name,
                'url' => $seo->url('/results'),
                'aggregateRating' => ['@type' => 'AggregateRating', 'ratingValue' => $figures['rating'], 'reviewCount' => $figures['reviews'], 'bestRating' => 5, 'worstRating' => 1],
                'review' => $reviews->take(10)->map(fn (SaleReview $r) => array_filter([
                    '@type' => 'Review', 'author' => ['@type' => 'Person', 'name' => $r->displayName()], 'datePublished' => $r->submitted_at?->toDateString(),
                    'reviewRating' => ['@type' => 'Rating', 'ratingValue' => $r->rating, 'bestRating' => 5], 'reviewBody' => $r->text,
                ]))->values()->all(),
            ]));
        }

        return Inertia::render('storefront/results', [
            'name' => $name,
            'private' => $storefront->is_house,
            'results' => $figures,
            'reviews' => $reviews->map(fn (SaleReview $r) => $r->toPublicArray())->values(),
        ]);
    }
}
