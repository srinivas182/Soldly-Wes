<?php

namespace App\Http\Middleware;

use App\Domain\Agency\Move\Assist\SupportAccess;
use App\Support\Brand;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While Soldly's support team works in an agency's back office (Sprint 34.5), only the move steps
 * are open to them. Going live, billing, ads, newsletters, texts and exporting contacts stay with
 * the principal, whatever the page or link.
 */
class LimitSupportSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->attributes->get('support_grant') !== null) {
            $name = (string) $request->route()?->getName();
            $staffPage = str_starts_with($name, 'admin.') || str_starts_with($name, 'support.');
            abort_unless($staffPage || in_array($name, SupportAccess::ALLOWED_ROUTES, true), 403, (Brand::name().' support can only do the move steps. The principal can do this.'));
        }

        return $next($request);
    }
}
