<?php

namespace App\Domain\Agency\Onboarding;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Notifications\LicenceVerified;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Jobs\SendToPortal;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * The SoldSolo team checks each agency's licence on the state register by hand (there is no
 * national API). Once verified the agency is active and listings held back from the portals
 * are queued.
 */
class LicenceVerification
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function verify(Agency $agency, User $by): void
    {
        if ($agency->isLicenceVerified()) {
            return;
        }

        $released = [];
        DB::transaction(function () use ($agency, $by, &$released): void {
            $agency->forceFill([
                'licence_verified_at' => now(),
                'licence_verified_by' => $by->id,
                'status' => $agency->status === AgencyStatus::Suspended ? AgencyStatus::Suspended : AgencyStatus::Active,
            ])->save();

            $held = ListingPortalState::query()
                ->where('status', PortalListingStatus::OnHold->value)
                ->whereIn('listing_id', $agency->listings()->select('id'));
            $released = (clone $held)->pluck('id')->all();
            $held->update(['status' => PortalListingStatus::Queued->value, 'attempts' => 0, 'updated_at' => now()]);

            $this->audit->log('agency.licence_verified', $agency, [], ['licence' => $agency->licence_number, 'state' => $agency->licence_state], $by);
        });

        // Send them now (Wes demo guide, 20 Dec 2026): before, nothing picked them up until the daily
        // "stuck listings" job, so a new agency's first listings missed the portals for a day.
        foreach ($released as $id) {
            SendToPortal::dispatch((int) $id)->afterCommit();
        }

        Notification::send($agency->principals(), new LicenceVerified);
    }

    public function revoke(Agency $agency, User $by): void
    {
        $agency->forceFill(['licence_verified_at' => null, 'licence_verified_by' => null, 'status' => AgencyStatus::Pending])->save();
        $this->audit->log('agency.licence_unverified', $agency, [], [], $by);
    }
}
