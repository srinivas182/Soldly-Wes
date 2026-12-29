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
    /** What support staff may change: the queues where they help customers (Sprint 48.10). */
    public const SUPPORT_MAY_CHANGE = [
        'admin.approvals.', 'admin.enquiries.', 'admin.trust.', 'admin.privacy.', 'admin.ideas.', 'admin.moves.',
        'admin.agencies.licence', 'admin.contracts.resend', 'admin.website-requests.', 'admin.marketplace.review', 'support.leave',
        'admin.private-selling.follow-up.', // Sprint 69.7: reminding a seller a buyer is waiting
    ];

    public static function supportMayChange(?string $routeName): bool
    {
        foreach (self::SUPPORT_MAY_CHANGE as $prefix) {
            if ($routeName !== null && str_starts_with($routeName, $prefix)) {
                return true;
            }
        }

        return false;
    }

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->isPlatformStaff(), 403);

        if ($roles !== []) {
            $allowed = array_map(fn (string $value) => PlatformRole::from($value), $roles);
            abort_unless(in_array($user->platform_role, $allowed, true), 403, 'Only a super admin can open this. Ask a super admin if you need it.');
        }

        // Support staff look, and act only on the customer-service queues (Sprint 48.10).
        if ($user->platform_role === PlatformRole::Support && ! $request->isMethodSafe() && ! self::supportMayChange($request->route()?->getName())) {
            abort(403, 'Support can look at this but not change it. Ask a super admin to make this change.');
        }

        // The test site's fixed code stands in for an authenticator app (demo mode only).
        if (! $user->hasTwoFactorEnabled() && ! TestTwoFactorCode::active()) {
            return redirect()->route('two-factor.edit')
                ->with('status', 'two-factor-required');
        }

        return $next($request);
    }
}
