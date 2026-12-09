<?php

namespace App\Http\Controllers\Areas;

use App\Domain\Listing\Models\Listing;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The seller menu's "Legal and documents": opens the Sprint 8 legal page for the seller's newest
 * listing.
 */
class SellerDocumentsController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $listing = Listing::acrossAgencies()->where('seller_id', $request->user()?->id)->latest('id')->first();

        return $listing === null
            ? to_route('seller.home')
            : to_route('seller.legal.show', ['listing' => $listing->public_id]);
    }
}
