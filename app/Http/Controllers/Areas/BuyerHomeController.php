<?php

namespace App\Http\Controllers\Areas;

use App\Domain\Buyer\BuyerHistory;
use App\Domain\Listing\Models\Listing;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Buyer back office home. The full dashboard (mockup 05) arrives in Sprint 9.4; signing in here
 * already claims the buyer's past offers, inspections and documents (Sprint 9.1).
 */
class BuyerHomeController extends Controller
{
    public function __invoke(Request $request, BuyerHistory $history): Response
    {
        if ($request->user() instanceof User) {
            $history->claim($request->user());
        }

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
