<?php

namespace App\Http\Middleware;

use App\Domain\Cells\Release\RequestHealth;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sprint 49.6: counts every page and API call, its time and whether it failed, for the release health
 * gate (soldly:cells:release-health). Health checks and internal calls are left out.
 */
class RecordRequestHealth
{
    public function __construct(private readonly RequestHealth $health) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $started = (float) $request->server('REQUEST_TIME_FLOAT', defined('LARAVEL_START') ? LARAVEL_START : microtime(true));
        if ($request->is('health', 'up', 'internal/*')) {
            return;
        }
        $this->health->record($response->getStatusCode(), (microtime(true) - $started) * 1000);
    }
}
