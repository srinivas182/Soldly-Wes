<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds how long SoldSolo took to build the page (Sprint 22.5) as a standard Server-Timing header,
 * so a load test run from far away can tell the server's own time from the time on the network.
 * Only the duration is shared, no details.
 */
class ServerTiming
{
    public function handle(Request $request, Closure $next): Response
    {
        $start = defined('LARAVEL_START') ? (float) LARAVEL_START : microtime(true);
        $response = $next($request);
        $response->headers->set('Server-Timing', sprintf('app;dur=%.1f', (microtime(true) - $start) * 1000), false);

        return $response;
    }
}
