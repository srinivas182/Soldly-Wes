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

    /** $helping: also an agency open the agent helps at today or hosts (Sprint 45.2), for its page and signing people in. */
    public function inspection(User $user, string $area, int $id, bool $helping = false): Inspection
    {
        $own = Inspection::query()->with('listing')->whereIn('listing_id', $this->listings($user, $area, 'inspections')->select('id'))->find($id);
        if ($own !== null) {
            return $own;
        }
        abort_unless($helping && $area === 'agent', 404);

        return $this->helping($user)->findOrFail($id);
    }

    /**
     * Inspections an agent helps at though the listing isn't theirs (Sprint 45.2): ones they host, and every open of
     * their agency today, so each agent at the door has their own sign-in QR.
     *
     * @return Builder<Inspection>
     */
    public function helping(User $user): Builder
    {
        $agencyId = $this->current->id();
        abort_if($agencyId === null, 404);
        $today = now('Australia/Sydney');

        return Inspection::query()->with('listing')->whereNull('cancelled_at')
            ->whereIn('listing_id', Listing::acrossAgencies()->where('agency_id', $agencyId)->whereNull('seller_id')->select('id'))
            ->where(fn (Builder $q) => $q->where('host_user_id', $user->id)
                ->orWhereBetween('starts_at', [$today->copy()->startOfDay()->utc(), $today->copy()->endOfDay()->utc()]));
    }
}
