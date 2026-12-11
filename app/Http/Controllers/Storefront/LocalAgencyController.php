<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Agency\Models\Agency;
use App\Domain\Marketing\Seo\Seo;
use App\Domain\Marketplace\MarketplaceDirectory;
use App\Domain\Marketplace\MarketplaceRanking;
use App\Domain\Marketplace\Models\AgencyMarketplace;
use App\Domain\Marketplace\Models\AgencyReview;
use App\Domain\Storefront\CurrentStorefront;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A local agency's Get Help profile on SoldSolo's own storefront: fixed prices, suburbs, licensed
 * agents, rating with its count and response time. No lead fees and no paid placement.
 */
class LocalAgencyController extends Controller
{
    public function __invoke(string $slug, CurrentStorefront $current, MarketplaceDirectory $directory, Seo $seo): Response
    {
        abort_unless($current->get()?->is_house === true, 404);
        $agency = Agency::query()->where('slug', $slug)->firstOrFail();
        $settings = AgencyMarketplace::query()->with(['suburbs', 'baseSuburb'])->where('agency_id', $agency->id)->where('active', true)->whereNotNull('terms_accepted_at')->first();
        abort_if($settings === null || ! $agency->isLicenceVerified(), 404);

        $seo->set(['title' => "{$agency->name}: fixed-price help for private sellers", 'description' => "Book {$agency->name} for a price review, open home or offer negotiation at a fixed price.", 'indexable' => true, 'canonical' => '/local-agents/'.$agency->slug]);

        return Inertia::render('storefront/local-agency', [
            'agency' => $directory->card($agency),
            'area' => [
                'suburbs' => $settings->suburbs->take(30)->map(fn ($s) => $s->name)->values(),
                'radius' => $settings->baseSuburb !== null && $settings->radius_km !== null ? "Within {$settings->radius_km} km of {$settings->baseSuburb->name}" : null,
            ],
            'full_service' => $settings->full_service_terms,
            'reviews' => AgencyReview::query()->with('seller')->where('agency_id', $agency->id)->whereIn('status', ['live', 'reported'])->latest('id')->limit(20)->get()
                ->map(fn (AgencyReview $r) => $r->toPublicArray())->values(),
            'ranking' => MarketplaceRanking::explanation(),
        ]);
    }
}
