<?php

namespace App\Http\Middleware;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Identity\Area;
use App\Domain\Identity\AreaResolver;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only lets a person into a back-office area they can use. Usage: ->middleware('area:agency').
 */
class EnsureArea
{
    /**
     * Agency pages an assistant does not use (Sprint 48.12): spending money, agents' performance and setup.
     * Settings, team, packages, storefront, portals, billing and payments are already for principals and admins.
     */
    public const NOT_FOR_ASSISTANTS = ['agency.ads', 'agency.agent-activity', 'agency.goals', 'agency.agent-numbers', 'agency.agent-tools',
        'agency.setup', 'agency.academy.manage', 'agency.partner', 'agency.earnings', 'agency.ai-credits'];

    public function __construct(private readonly AreaResolver $areas) {}

    public function handle(Request $request, Closure $next, string $area): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        if (! $this->areas->canUse($user, Area::from($area))) {
            // An agent who opens the agency's home page goes to their own back office (tester report,
            // 19 Dec 2026). Other agency pages, and every other area, still say no.
            if ($area === 'agency' && $request->isMethod('GET') && $request->route()?->getName() === 'agency.home'
                && $this->areas->canUse($user, Area::Agent)) {
                return redirect('/agent');
            }
            abort(403);
        }

        if ($area === 'agency' && app(CurrentAgency::class)->role() === AgencyRole::Assistant && self::notForAssistants($request->route()?->getName())) {
            abort(403, 'Assistants don’t use this page. Ask your principal or office manager.');
        }

        return $next($request);
    }

    public static function notForAssistants(?string $routeName): bool
    {
        foreach (self::NOT_FOR_ASSISTANTS as $prefix) {
            if ($routeName !== null && ($routeName === $prefix || str_starts_with($routeName, $prefix.'.'))) {
                return true;
            }
        }

        return false;
    }
}
