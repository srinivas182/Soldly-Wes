<?php

namespace App\Http\Middleware;

use App\Domain\Demo\Demo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Keeps every page of the demo site out of search engines (Sprint 14.6). */
class DemoHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (Demo::enabled()) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
