<?php

namespace App\Http\Middleware;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Shared\Tenancy\CurrentAgency;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows the request only if the user acts for an agency with one of the given roles.
 *
 * Usage: ->middleware('agency.role:principal,admin'). With no roles, any agency member passes.
 */
class EnsureAgencyRole
{
    public function __construct(private readonly CurrentAgency $currentAgency) {}

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $role = $this->currentAgency->role();

        abort_if($role === null, 403, 'You need to be a member of an agency to see this page.');

        if ($roles !== []) {
            // AgencyRole::from() fails loudly on a mistyped role in a route definition.
            $allowed = array_map(fn (string $value): string => AgencyRole::from($value)->value, $roles);

            if (! in_array($role->value, $allowed, true)) {
                abort(403, $this->whoCan(array_values($allowed)));
            }
        }

        return $next($request);
    }

    /**
     * Says who can do it, by name where there is one (Sprint 48.11), e.g. "Only the principal can do this. Ask Jess Morgan."
     *
     * @param  list<string>  $allowed
     */
    private function whoCan(array $allowed): string
    {
        $labels = array_map(fn (string $v) => strtolower(AgencyRole::from($v)->label()), $allowed);
        $who = count($labels) === 1 ? 'the '.$labels[0] : 'the '.implode(' or ', $labels);
        $agency = $this->currentAgency->get();
        $names = $agency === null ? [] : $agency->memberships()->where('status', 'active')->whereIn('role', $allowed)->with('user:id,name')
            ->limit(2)->get()->map(fn ($m) => $m->user?->name)->filter()->values()->all();

        return 'Only '.$who.' can do this.'.($names !== [] ? ' Ask '.implode(' or ', $names).'.' : '');
    }
}
