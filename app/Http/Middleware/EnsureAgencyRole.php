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
            $allowed = array_map(fn (string $value) => AgencyRole::from($value), $roles);
            abort_unless(in_array($role, $allowed, true), 403, 'Your role at this agency does not allow this.');
        }

        return $next($request);
    }
}
