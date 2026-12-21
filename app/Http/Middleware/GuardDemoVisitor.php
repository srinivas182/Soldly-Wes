<?php

namespace App\Http\Middleware;

use App\Domain\Demo\DemoAgencyEntry;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Visitors who opened the demo agency with one click (Sprint 52.4) share its principal's sign-in, so they can look
 * around and try things, but can't change that sign-in: profile, password, two-step login or closing the account.
 */
class GuardDemoVisitor
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() && $request->hasSession() && $request->session()->get(DemoAgencyEntry::SESSION) === true) {
            return back()->with('status', 'The demo agency’s sign-in can’t be changed. Start a free trial to set up your own.');
        }

        return $next($request);
    }
}
