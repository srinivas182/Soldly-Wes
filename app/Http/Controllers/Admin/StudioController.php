<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Listing\Models\Listing;
use App\Http\Controllers\Concerns\EditsListings;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/** The SoldSolo team edits listings on SoldSolo's own storefront. */
class StudioController extends Controller
{
    use EditsListings;

    protected function find(Request $request, string $listing): Listing
    {
        return Listing::acrossAgencies()->whereNull('agency_id')->where('public_id', $listing)->firstOrFail();
    }

    protected function area(): string
    {
        return 'admin';
    }
}
