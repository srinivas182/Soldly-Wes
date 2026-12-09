<?php

namespace App\Domain\Inspection;

use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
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
    public function listings(User $user, string $area): Builder
    {
        $query = Listing::acrossAgencies();
        if ($area === 'seller') {
            return $query->where('seller_id', $user->id);
        }
        $agencyId = $this->current->id();
        abort_if($agencyId === null, 404);
        $query->where('agency_id', $agencyId)->whereNull('seller_id');

        return $area === 'agent' ? $query->where('lead_agent_id', $user->id) : $query;
    }

    public function inspection(User $user, string $area, int $id): Inspection
    {
        return Inspection::query()->with('listing')->whereIn('listing_id', $this->listings($user, $area)->select('id'))->findOrFail($id);
    }
}
