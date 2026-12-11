<?php

namespace App\Http\Middleware;

use App\Domain\Storefront\CurrentStorefront;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limits a route to one kind of site: `site:platform` (SoldSolo for agencies and back offices)
 * or `site:storefront`, or `site:developers` (the developer portal). Anything else gets a 404, so each site only shows its own pages.
 */
class RequireSite
{
    public function __construct(private readonly CurrentStorefront $current) {}

    public function handle(Request $request, Closure $next, string $site): Response
    {
        $onStorefront = $this->current->has();
        $onDevelopers = $request->attributes->get('site') === 'developers';

        abort_if($site === 'platform' && ($onStorefront || $onDevelopers), 404);
        abort_if($site === 'storefront' && ! $onStorefront, 404);
        abort_if($site === 'developers' && ! $onDevelopers, 404);

        return $next($request);
    }
}
