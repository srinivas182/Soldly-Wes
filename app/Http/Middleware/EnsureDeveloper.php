<?php

namespace App\Http\Middleware;

use App\Domain\Developer\Models\Developer;
use App\Domain\Identity\TwoFactor\TestTwoFactorCode;
use App\Models\User;
use App\Support\Brand;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The developer portal's own pages (Sprint 13.1): a developer account with two-factor
 * authentication turned on, and not suspended.
 */
class EnsureDeveloper
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User $user */
        $user = $request->user();
        $developer = Developer::query()->where('user_id', $user->id)->first();
        if ($developer === null) {
            return redirect('/signup');
        }
        if (! $user->hasTwoFactorEnabled() && ! TestTwoFactorCode::active()) {
            return redirect('/settings/two-factor')->with('status', 'Turn on two-factor authentication to use the developer portal.');
        }
        abort_if($developer->status !== 'active', 403, 'Your developer account is suspended. Email developers@'.Brand::domain().'.');
        $request->attributes->set('developer', $developer);

        return $next($request);
    }
}
