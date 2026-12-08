<?php

namespace App\Http\Controllers\Areas;

use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Checklist\ChecklistRegistry;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Agency back office home. Today's actions, revenue and team (mockup 03) grow over later sprints.
 */
class AgencyHomeController extends Controller
{
    public function __invoke(CurrentAgency $currentAgency, ChecklistRegistry $checklists): Response
    {
        $agency = $currentAgency->get();
        abort_if($agency === null, 403);

        $listings = Listing::query()->with(['portalStates.portal'])->latest('updated_at')->get();

        $portalRows = $listings->take(6)->map(fn (Listing $listing) => [
            'id' => $listing->public_id,
            'address' => $listing->displayAddress(),
            'status' => $listing->status->value,
            'statusLabel' => $listing->status->label(),
            'portals' => $listing->portalStates->map(fn (ListingPortalState $state) => [
                'portal' => $state->portal?->name,
                'status' => $state->status->value,
                'label' => $state->status->label(),
                'error' => $state->last_error,
            ])->values(),
        ])->values();

        return Inertia::render('areas/agency/home', [
            'agencyName' => $agency->name,
            'stats' => [
                'activeListings' => $listings->filter(fn (Listing $l) => $l->status->isPublic())->count(),
                'drafts' => $listings->where('status', ListingStatus::Draft)->count(),
                'newEnquiries' => Enquiry::query()->where('status', 'new')->count(),
                'team' => $agency->members()->count(),
            ],
            'portalRows' => $portalRows,
            'checklist' => $checklists->evaluate('agency_onboarding', $agency),
        ]);
    }
}
