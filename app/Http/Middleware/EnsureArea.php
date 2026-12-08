<?php

namespace App\Http\Middleware;

use App\Domain\Identity\Area;
use App\Domain\Identity\AreaResolver;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only lets a person into a back-office area they can use. Usage: ->middleware('area:agency').
 */
class EnsureArea
{
    public function __construct(private readonly AreaResolver $areas) {}

    public function handle(Request $request, Closure $next, string $area): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && $this->areas->canUse($user, Area::from($area)), 403);

        return $next($request);
    }
}
