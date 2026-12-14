<?php

namespace App\Http\Middleware;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Agency\Move\Assist\SupportAccess;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chooses the agency a signed-in member is acting for: the one picked in this session if the
 * membership is still active, otherwise their first active membership.
 */
class SetCurrentAgency
{
    public const SESSION_KEY = 'current_agency_id';

    public function __construct(private readonly CurrentAgency $currentAgency, private readonly SupportAccess $support) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Start every request with no agency, so nothing carries over between requests
        // in long-running workers.
        $this->currentAgency->clear();
        $user = $request->user();

        // Soldly support working in an agency's back office with its permission (Sprint 34.5): acts as
        // an admin of that agency, limited to the move steps by LimitSupportSession.
        if ($user instanceof User && $user->isPlatformStaff() && $request->hasSession()) {
            $grant = $this->support->current($user, $request->session());
            if ($grant !== null && $grant->agency !== null) {
                $this->currentAgency->set($grant->agency, AgencyRole::Admin);
                $request->attributes->set('support_grant', $grant);

                return $next($request);
            }
        }

        if ($user instanceof User) {
            $membership = $this->membershipFor($user, $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null);

            if ($membership !== null && $membership->agency !== null) {
                $this->currentAgency->set($membership->agency, $membership->role);

                if ($request->hasSession()) {
                    $request->session()->put(self::SESSION_KEY, $membership->agency_id);
                }
            }
        }

        return $next($request);
    }

    private function membershipFor(User $user, mixed $preferredAgencyId): ?AgencyMembership
    {
        $query = $user->memberships()
            ->with('agency')
            ->where('status', 'active')
            ->whereHas('agency', fn ($agency) => $agency->where('status', '!=', AgencyStatus::Suspended->value));

        if (is_numeric($preferredAgencyId)) {
            $preferred = (clone $query)->where('agency_id', (int) $preferredAgencyId)->first();

            if ($preferred !== null) {
                return $preferred;
            }
        }

        return $query->orderBy('id')->first();
    }
}
