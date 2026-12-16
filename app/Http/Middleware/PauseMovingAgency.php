<?php

namespace App\Http\Middleware;

use App\Domain\Shared\Tenancy\CurrentAgency;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While an agency moves to another cell (Sprint 49.4), its people can look but not change anything; once
 * moved, the copy left behind stays read-only.
 */
class PauseMovingAgency
{
    public function __construct(private readonly CurrentAgency $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $status = $this->current->get()?->getAttribute('cell_move_status');
        if (in_array($status, ['moving', 'moved'], true) && ! $request->isMethodSafe() && ! $request->is('logout')) {
            abort(423, $status === 'moving'
                ? 'Your agency is being moved to a new server. Changes are paused for a few minutes; please try again shortly.'
                : 'Your agency has moved to a new server. Please sign in again to carry on.');
        }

        return $next($request);
    }
}
