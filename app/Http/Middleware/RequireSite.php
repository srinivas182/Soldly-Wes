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
    /**
     * Main-site search addresses people also try on an agency's storefront (Sprint 48.11): sent to the
     * storefront's own search instead of a 404.
     */
    private const STOREFRONT_EQUIVALENTS = ['buy' => '/properties', 'rent' => '/properties?type=rent', 'sold' => '/properties?sold=1'];

    public function __construct(private readonly CurrentStorefront $current) {}

    public function handle(Request $request, Closure $next, string $site): Response
    {
        $onStorefront = $this->current->has();
        $onDevelopers = $request->attributes->get('site') === 'developers';

        if ($site === 'platform' && $onStorefront && $request->isMethod('GET') && isset(self::STOREFRONT_EQUIVALENTS[trim($request->path(), '/')])) {
            return redirect(self::STOREFRONT_EQUIVALENTS[trim($request->path(), '/')], 301);
        }
        // Sprint 71.8 (Akshay, 31 Dec): with one sign-in across subdomains, HQ staff can land on homes.soldsolo.com.au/admin;
        // HQ lives on the platform's own address, so they are sent there instead of a 404 whose buttons loop back.
        $path = trim($request->path(), '/');
        if ($site === 'platform' && $onStorefront && $request->isMethod('GET') && ($path === 'admin' || str_starts_with($path, 'admin/'))) {
            $platform = (string) config('soldly.domains.platform');
            // Only from the platform's own subdomains: an agency on its own domain keeps a plain 404 (no sign of SoldSolo).
            if ($platform !== '' && str_ends_with(strtolower($request->getHost()), '.'.strtolower($platform))) {
                return redirect()->away($request->getScheme().'://'.$platform.$request->getRequestUri());
            }
        }
        abort_if($site === 'platform' && ($onStorefront || $onDevelopers), 404);
        abort_if($site === 'storefront' && ! $onStorefront, 404);
        abort_if($site === 'developers' && ! $onDevelopers, 404);

        return $next($request);
    }
}
