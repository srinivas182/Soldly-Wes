<?php

namespace App\Http\Middleware;

use App\Domain\AgentTools\AgentTools;
use App\Domain\Shared\Tenancy\CurrentAgency;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** "tool:plans" on a route: the agent tool must be on for this agent (Sprint 33.9). */
class EnsureToolEnabled
{
    public function __construct(private readonly AgentTools $tools, private readonly CurrentAgency $current) {}

    public function handle(Request $request, Closure $next, string $tool): Response
    {
        $agencyId = $this->current->id();
        if ($agencyId !== null) {
            $this->tools->ensure($agencyId, $request->user()?->getAuthIdentifier() !== null ? (int) $request->user()->getAuthIdentifier() : null, $tool);
        }

        return $next($request);
    }
}
