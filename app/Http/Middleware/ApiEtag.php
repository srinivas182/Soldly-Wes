<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API v2 reads carry an ETag; a matching If-None-Match answers 304 with no body, so websites
 * can cache and only download what changed (Sprint 13.2).
 */
class ApiEtag
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! $request->isMethod('GET') || $response->getStatusCode() !== 200 || ! $response instanceof JsonResponse) {
            return $response;
        }
        $etag = '"'.hash('sha256', (string) $response->getContent()).'"';
        $response->headers->set('ETag', $etag);
        $response->headers->set('Cache-Control', 'private, no-cache');
        $match = array_map(fn (string $t) => trim(str_replace('W/', '', $t)), explode(',', (string) $request->headers->get('If-None-Match', '')));
        if (in_array($etag, $match, true)) {
            $response->setNotModified();
        }

        return $response;
    }
}
