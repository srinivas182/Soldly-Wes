<?php

namespace App\Http\Middleware;

use App\Domain\Identity\Devices\Devices;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends a session that was signed out from another device, or by "Sign out everywhere", "This wasn't
 * me" or a password change (Sprint 62.2). Works with any session store, Redis included.
 */
class EndSignedOutSessions
{
    public function __construct(private readonly Devices $devices) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();
        if ($user instanceof User && $request->hasSession() && $this->devices->ended($user, $request)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => 'You were signed out. Please sign in again.'], 401)
                : redirect('/login')->with('status', 'You were signed out on this device. Please sign in again.');
        }

        return $next($request);
    }
}
