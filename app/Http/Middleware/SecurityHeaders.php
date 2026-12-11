<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers on every web page (Sprint 22.1). The edge server adds HSTS, nosniff and the
 * referrer policy; these are the ones that depend on the app:
 *
 * - No other site may frame SoldSolo pages (clickjacking). SoldSolo frames its own pages, for
 *   example the website builder preview, so the same origin is allowed.
 * - No plugins, and no changing the base address of relative links.
 * - Browser features: the microphone only for SoldSolo itself (the Copilot's voice input) and
 *   location for "near me" searches; camera, USB and payment requests from other sites are off.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;
        if (! $headers->has('X-Frame-Options')) {
            $headers->set('X-Frame-Options', 'SAMEORIGIN');
        }
        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', "frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
        }
        $headers->set('Permissions-Policy', 'camera=(), microphone=(self), geolocation=(self), payment=(self), usb=(), interest-cohort=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');

        return $response;
    }
}
