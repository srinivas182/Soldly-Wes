<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * "throttle:5,1" limits each action on its own (Wes demo guide, 20 Dec 2026).
 *
 * Laravel keys a plain limit by the signed-in user alone, so every throttled route shared one
 * counter per person: after a few ordinary actions elsewhere, a strict limit such as "Preview the
 * first sync" (5 a minute) said "Too many tries" on the first click. The key now also names the
 * route. Named limiters (throttle:api, throttle:address-lookup) keep their own keys.
 */
class ThrottlePerRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();
        $action = $route === null ? '' : ($route->getName() ?? implode('|', $route->methods()).' '.$route->uri());

        return sha1(parent::resolveRequestSignature($request).'|'.$action);
    }
}
