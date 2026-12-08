<?php

use App\Http\Middleware\EnsureAgencyRole;
use App\Http\Middleware\EnsureArea;
use App\Http\Middleware\EnsurePlatformStaff;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetCurrentAgency;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            SetCurrentAgency::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'agency.role' => EnsureAgencyRole::class,
            'area' => EnsureArea::class,
            'platform' => EnsurePlatformStaff::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
