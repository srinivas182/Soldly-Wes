<?php

namespace App\Http\Middleware;

use App\Domain\Widget\WidgetKeys;
use App\Support\Brand;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The website widget's addresses (Sprint 13.4): a publishable key (?key=) that works only on the
 * agency's own sites, checked against the browser's Origin, with CORS for those sites only.
 */
class WidgetAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $origin = $request->headers->get('Origin') ?? $request->headers->get('Referer');
        $access = WidgetKeys::check((string) $request->query('key', ''), $origin);
        if ($access === null) {
            return response()->json(['error' => 'not_allowed', 'message' => 'This widget key doesn’t work on this website. Add the site on '.Brand::name().'’s Website page.'], 403);
        }
        $request->attributes->set('widget', $access);
        $allow = (string) $request->headers->get('Origin');
        $response = $request->isMethod('OPTIONS') ? response('', 204) : $next($request);
        if ($allow !== '') {
            $response->headers->set('Access-Control-Allow-Origin', $allow);
            $response->headers->set('Vary', 'Origin');
            $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Accept');
            $response->headers->set('Access-Control-Max-Age', '86400');
        }

        return $response;
    }
}
