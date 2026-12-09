<?php

namespace App\Domain\Inspection;

use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketplace\HelpAccess;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Listings whose inspections someone runs: the private seller's own, or the agency's (agents: theirs). */
class InspectionAccess
{
    public function __construct(private readonly CurrentAgency $current) {}

    /**
     * @return Builder<Listing>
     */
    public function listings(User $user, string $area, ?string $helpScope = null): Builder
    {
        $query = Listing::acrossAgencies();
        if ($area === 'seller') {
            return $query->where('seller_id', $user->id);
        }
        $agencyId = $this->current->id();
        abort_if($agencyId === null, 404);
        // A private seller's listing the agency is booked to work on through Get Help (Sprint 10.3).
        $helped = $helpScope !== null ? app(HelpAccess::class)->listingIds($agencyId, $area === 'agent' ? $user->id : null, $helpScope) : [];

        return $query->where(function (Builder $q) use ($agencyId, $area, $user, $helped): void {
            $q->where(function (Builder $own) use ($agencyId, $area, $user): void {
                $own->where('agency_id', $agencyId)->whereNull('seller_id');
                if ($area === 'agent') {
                    $own->where('lead_agent_id', $user->id);
                }
            });
            if ($helped !== []) {
                $q->orWhereIn('id', $helped);
            }
        });
    }

    public function inspection(User $user, string $area, int $id): Inspection
    {
        return Inspection::query()->with('listing')->whereIn('listing_id', $this->listings($user, $area, 'inspections')->select('id'))->findOrFail($id);
    }
}
