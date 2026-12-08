<?php

namespace App\Http\Controllers\Seller;

use App\Domain\Listing\Models\Listing;
use App\Http\Controllers\Concerns\EditsListings;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/** The seller edits their own listing. */
class StudioController extends Controller
{
    use EditsListings;

    protected function find(Request $request, string $listing): Listing
    {
        return Listing::acrossAgencies()->where('public_id', $listing)->where('seller_id', $request->user()?->getAuthIdentifier())->firstOrFail();
    }

    protected function area(): string
    {
        return 'seller';
    }
}
