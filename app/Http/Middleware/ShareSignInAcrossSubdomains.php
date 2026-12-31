<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * One sign-in across the platform's own subdomains (Sprint 70.13, owner decision 31 Dec 2026).
 *
 * Signed in on Soldly Homes means signed in on every agency website under the platform domain
 * (northbank.soldsolo.com.au and the like), so a buyer's details fill in on any listing. Before this the
 * session cookie belonged to one host, and a buyer who opened an agency listing from their buyer area saw blank forms.
 *
 * Only for hosts under the platform domain: an agency on its own domain keeps a sign-in of its own, because a
 * browser refuses a cookie for a domain the page is not on. The shared cookie has its own name, so the old
 * one-host cookies do not clash with it (everyone signs in once more after the change).
 * Safe to share: every subdomain is served by this app, and no agency can run its own scripts on its pages.
 * An explicit SESSION_DOMAIN in the environment always wins.
 */
final class ShareSignInAcrossSubdomains
{
    public function handle(Request $request, Closure $next): Response
    {
        $domain = self::sharedDomain($request->getHost());
        if ($domain !== null) {
            config(['session.domain' => $domain, 'session.cookie' => config('session.cookie').'_all']);
        }

        return $next($request);
    }

    /** The cookie domain to share for this host, or null to keep the cookie on the host alone. */
    public static function sharedDomain(string $host): ?string
    {
        if (config('session.domain') !== null || ! (bool) config('soldly.shared_sign_in', true)) {
            return null;
        }
        $platform = strtolower((string) config('soldly.domains.platform'));
        $host = strtolower($host);
        // A real domain name only: not localhost, not an IP address.
        if (! str_contains($platform, '.') || filter_var($platform, FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        return $host === $platform || str_ends_with($host, '.'.$platform) ? '.'.$platform : null;
    }
}
