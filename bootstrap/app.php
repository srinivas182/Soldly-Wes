<?php

use App\Http\Middleware\AuthenticateApiClient;
use App\Http\Middleware\EnsureAgencyRole;
use App\Http\Middleware\EnsureArea;
use App\Http\Middleware\EnsureDeveloper;
use App\Http\Middleware\EnsurePlatformStaff;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IdentifyStorefront;
use App\Http\Middleware\RequireSite;
use App\Http\Middleware\SetCurrentAgency;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            IdentifyStorefront::class,
            SetCurrentAgency::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Stripe signs its webhooks; they carry no CSRF token.
        $middleware->validateCsrfTokens(except: ['webhooks/stripe', 'webhooks/portals/*', 'webhooks/inbound/*', 'webhooks/twilio/*', 'webhooks/verification/*', 'buyer-alerts/*/unsubscribe', 'proposals/*/views']);

        $middleware->alias([
            'agency.role' => EnsureAgencyRole::class,
            'api.client' => AuthenticateApiClient::class,
            'area' => EnsureArea::class,
            'platform' => EnsurePlatformStaff::class,
            'site' => RequireSite::class,
            'developer' => EnsureDeveloper::class,
        ]);

        // Pages of the other site answer 404 before any sign-in redirect.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: IdentifyStorefront::class);
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: RequireSite::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
