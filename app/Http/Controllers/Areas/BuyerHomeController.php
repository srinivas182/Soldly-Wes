<?php

namespace App\Http\Controllers\Areas;

use App\Domain\Listing\Models\Listing;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Buyer back office home. Matching, alerts and offers (mockup 05) arrive in Sprint 2.
 */
class BuyerHomeController extends Controller
{
    public function __invoke(): Response
    {
        $latest = Listing::acrossAgencies()
            ->published()
            ->latest('listed_at')
            ->limit(6)
            ->get()
            ->map(fn (Listing $listing) => [
                'id' => $listing->public_id,
                'address' => $listing->displayAddress(),
                'price' => $listing->price_display,
                'beds' => $listing->bedrooms,
                'baths' => $listing->bathrooms,
                'cars' => $listing->car_spaces,
                'privateSale' => $listing->isPrivateSale(),
            ]);

        return Inertia::render('areas/buyer/home', ['latest' => $latest]);
    }
}
