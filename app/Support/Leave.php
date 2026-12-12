<?php

namespace App\Support;

use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends the browser to a payment or sign-up page. Real Stripe pages are on another site, so Inertia
 * answers 409 with the address and the browser goes there (the 409 shows in the browser's network
 * log; that is how Inertia leaves the app). On the demo site those steps go to SoldSolo's own demo
 * pages instead, so a normal redirect is used and nothing is logged (Sprint 23.3, AO-07).
 */
final class Leave
{
    public static function to(string $url): Response
    {
        return self::isOwnDemoPage($url) ? redirect()->to($url) : Inertia::location($url);
    }

    private static function isOwnDemoPage(string $url): bool
    {
        $app = parse_url((string) config('app.url'));
        $to = parse_url($url);
        if (! is_array($app) || ! is_array($to) || ! isset($to['host'], $app['host'])) {
            return false;
        }

        return strcasecmp($to['host'], $app['host']) === 0 && str_starts_with($to['path'] ?? '', '/demo/');
    }
}
