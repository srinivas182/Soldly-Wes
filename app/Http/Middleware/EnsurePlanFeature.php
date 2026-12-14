<?php

namespace App\Http\Middleware;

use App\Domain\AgentTools\AgentTools;
use App\Domain\Shared\Tenancy\CurrentAgency;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** "plan.feature:api" on a route: the agency's plan must include the feature (Sprint 38.2). */
class EnsurePlanFeature
{
    public function __construct(private readonly AgentTools $tools, private readonly CurrentAgency $current) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $agencyId = $this->current->id();
        if ($agencyId !== null) {
            $this->tools->ensurePlanFeature($agencyId, $feature);
        }

        return $next($request);
    }
}
