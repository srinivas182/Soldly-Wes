<?php

namespace App\Http\Middleware;

use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Identity\TwoFactor\TestTwoFactorCode;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform staff only. Usage: 'platform' (any staff) or 'platform:super_admin'.
 *
 * Staff must have two-step login turned on; anyone without it is sent to set it up first.
 */
class EnsurePlatformStaff
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->isPlatformStaff(), 403);

        if ($roles !== []) {
            $allowed = array_map(fn (string $value) => PlatformRole::from($value), $roles);
            abort_unless(in_array($user->platform_role, $allowed, true), 403);
        }

        // The test site's fixed code stands in for an authenticator app (demo mode only).
        if (! $user->hasTwoFactorEnabled() && ! TestTwoFactorCode::active()) {
            return redirect()->route('two-factor.edit')
                ->with('status', 'two-factor-required');
        }

        return $next($request);
    }
}
