<?php

namespace App\Http\Controllers\Leads;

use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inspection\InspectionTimes;
use App\Domain\Listing\Coach\Models\ListingCoachCheck;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The agency's listings ("Listings and pipeline") and an agent's own ("My listings", Sprint 11.2):
 * status, days on market, enquiries in the last week and the next inspection.
 */
class ListingsController extends Controller
{
    public function __invoke(Request $request, CurrentAgency $current): Response
    {
        $area = $request->route('area') === 'agent' ? 'agent' : 'agency';
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $query = Listing::acrossAgencies()->with('leadAgent')->where('agency_id', (int) $current->id())->whereNull('seller_id')->whereNotIn('status', ['archived']);
        if ($area === 'agent') {
            $query->where('lead_agent_id', $user->id);
        }
        $listings = $query->latest('id')->limit(300)->get();
        $ids = $listings->pluck('id');
        $coach = ListingCoachCheck::query()->whereIn('listing_id', $ids)->orderBy('week_starting')->get()->keyBy('listing_id'); // the latest check of each
        $enquiries = Enquiry::acrossAgencies()->whereIn('listing_id', $ids)->where('received_at', '>=', now()->subDays(7))->selectRaw('listing_id, count(*) as n')->groupBy('listing_id')->pluck('n', 'listing_id');
        $next = Inspection::query()->whereIn('listing_id', $ids)->upcoming()->orderBy('starts_at')->get()->unique('listing_id')->keyBy('listing_id');

        return Inertia::render('pipeline/listings', [
            'area' => $area,
            'listings' => $listings->map(fn (Listing $l) => [
                'id' => $l->public_id,
                'address' => $l->displayAddress(),
                'status' => $l->status->label(),
                'agent' => $l->leadAgent?->name,
                'price' => $l->price_display,
                'days' => $l->listed_at !== null ? (int) $l->listed_at->diffInDays($l->sold_at ?? now()) : null,
                'enquiries' => (int) ($enquiries[$l->id] ?? 0),
                'coach' => ($c = $coach->get($l->id)) !== null ? ['recommendation' => $c->recommendation, 'label' => ListingCoachCheck::RECOMMENDATIONS[$c->recommendation] ?? '', 'headline' => $c->headline, 'reasons' => $c->reasons] : null, // Sprint 16.1
                'next_inspection' => ($i = $next->get($l->id)) !== null ? InspectionTimes::label($i) : null,
            ])->values(),
        ]);
    }
}
