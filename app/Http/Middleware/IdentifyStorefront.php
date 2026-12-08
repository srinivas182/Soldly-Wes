<?php

namespace App\Http\Middleware;

use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Storefront\StorefrontResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Routes each request to the platform site or a storefront by host name. Unknown hosts and
 * paused storefronts get a 404. Health checks answer on every host.
 */
class IdentifyStorefront
{
    public function __construct(
        private readonly StorefrontResolver $resolver,
        private readonly CurrentStorefront $current,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->current->set(null);

        if ($request->is('health', 'up')) {
            return $next($request);
        }

        $site = $this->resolver->resolve($request->getHost());

        if ($site === null) {
            abort(404);
        }

        if ($site instanceof Storefront) {
            abort_unless($site->isActive(), 404);
            $this->current->set($site);
        }

        return $next($request);
    }
}
