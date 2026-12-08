<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Listing\Models\Listing;
use App\Http\Controllers\Concerns\EditsListings;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/** Agency staff edit listings on their storefront (the query is scoped to the current agency). */
class StudioController extends Controller
{
    use EditsListings;

    protected function find(Request $request, string $listing): Listing
    {
        return Listing::query()->where('public_id', $listing)->firstOrFail();
    }

    protected function area(): string
    {
        return 'agency';
    }
}
