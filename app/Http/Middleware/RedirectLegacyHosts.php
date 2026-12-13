<?php

namespace App\Http\Middleware;

use App\Support\LegacyHosts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The move from soldsolo.com.au to soldly.com.au (Sprint 32.3): pages on an old address answer
 * with a permanent redirect to the same path and query on the new one. Webhooks, feeds, OAuth
 * callbacks, the API and anything that isn't a GET are served where they arrive, so partners
 * still using an old address keep working during the change-over.
 */
class RedirectLegacyHosts
{
    /** Paths served on the old address instead of redirected. */
    private const IN_PLACE = ['api/*', 'webhooks/*', 'crm/webhooks/*', 'feeds/*', 'oauth/*', 'internal/*', 'mcp', 'up', '*/callback', 'auth/*/callback'];

    public function __construct(private readonly LegacyHosts $hosts) {}

    public function handle(Request $request, Closure $next): Response
    {
        $target = $this->hosts->target($request->getHost());
        if ($target === null || ! in_array($request->getMethod(), ['GET', 'HEAD'], true) || $request->is(...self::IN_PLACE)) {
            return $next($request);
        }

        return redirect()->away('https://'.$target.$request->getRequestUri(), 301)
            ->header('Cache-Control', 'public, max-age=86400');
    }
}
