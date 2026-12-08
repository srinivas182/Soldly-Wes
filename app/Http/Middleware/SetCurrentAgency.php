<?php

namespace App\Http\Middleware;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\AgencyMembership;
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

    public function __construct(private readonly CurrentAgency $currentAgency) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Start every request with no agency, so nothing carries over between requests
        // in long-running workers.
        $this->currentAgency->clear();
        $user = $request->user();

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
