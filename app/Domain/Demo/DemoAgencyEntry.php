<?php

namespace App\Domain\Demo;

use App\Console\Commands\DemoAccounts;
use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\AgencyMembership;
use App\Models\User;

/**
 * "Open the demo agency" on the home page (Sprint 52.4): one click signs a visitor in as the demo agency's principal.
 * Only where the whole site is the demo (SOLDLY_DEMO), and only into the principal of the demo agency the demo
 * builds, never any other account.
 */
class DemoAgencyEntry
{
    /** Set on the session of a visitor who came in this way, so they can't change the demo sign-in. */
    public const SESSION = 'demo_visitor';

    public function available(): bool
    {
        return Demo::enabled() && $this->principal() !== null;
    }

    /** The demo agency's principal, or null when the demo has not been built. */
    public function principal(): ?User
    {
        $email = DemoAccounts::TEAM[0][1];
        $user = User::query()->where('email', $email)->first();
        if ($user === null) {
            return null;
        }
        $isPrincipal = AgencyMembership::query()->where('user_id', $user->id)->where('role', AgencyRole::Principal->value)
            ->whereHas('agency', fn ($q) => $q->where('email', DemoAccounts::AGENCY_EMAIL))->exists();

        return $isPrincipal ? $user : null;
    }
}
