<?php

namespace App\Http\Controllers\Agent;

use App\Domain\Listing\Models\Listing;
use App\Http\Controllers\Concerns\EditsListings;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Agents edit the listings they lead (Sprint 24.2): the same Studio as the agency area, limited to
 * the current agency's listings where they are the listing agent. ListingAccess decides what they
 * may change.
 */
class StudioController extends Controller
{
    use EditsListings;

    protected function find(Request $request, string $listing): Listing
    {
        return Listing::query()->where('public_id', $listing)->whereNull('seller_id')
            ->where('lead_agent_id', $request->user()?->getAuthIdentifier())->firstOrFail();
    }

    protected function area(): string
    {
        return 'agent';
    }
}
