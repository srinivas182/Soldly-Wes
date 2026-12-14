<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agency\Move\AgencyMoves;
use App\Domain\Agency\Move\Assist\SupportAccess;
use App\Domain\Agency\Move\Assist\SupportGrant;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Soldly's team: the assisted moves queue, shown on the moves page (Sprint 34.5). */
class AssistedMovesController extends Controller
{
    public function __construct(private readonly SupportAccess $access, private readonly AgencyMoves $moves) {}

    /** @return list<array<string, mixed>> */
    public function queue(): array
    {
        $grants = SupportGrant::query()->with(['agency', 'assignee:id,name'])->where(fn ($q) => $q->where('status', 'active')->orWhere('updated_at', '>=', now()->subDays(30)))
            ->orderByRaw("case when status = 'active' then 0 else 1 end")->orderBy('access_until')->limit(200)->get();

        return array_values($grants->map(function (SupportGrant $g): array {
            $move = $g->agency !== null ? $this->moves->for($g->agency) : null;

            return [
                'id' => $g->id, 'agency' => $g->agency?->name, 'notes' => $g->notes, 'scope' => array_values(array_map(fn ($s) => SupportAccess::SCOPE[$s] ?? $s, $g->scope)),
                'status' => $g->isOpen() ? 'active' : $g->status, 'until' => $g->access_until->toIso8601String(), 'renewals' => $g->renewals,
                'assignee' => $g->assignee?->name, 'more_time_requested' => $g->more_time_requested_at !== null,
                'from' => $move !== null ? $this->moves->sourceLabel($move) : null,
                'progress' => $move !== null && $g->agency !== null ? array_intersect_key($this->moves->progress($g->agency, $move), array_flip(['done', 'total'])) : null,
            ];
        })->all());
    }

    public function assign(Request $request, int $grant): RedirectResponse
    {
        $this->access->assign(SupportGrant::query()->findOrFail($grant), $this->authUser($request));

        return back();
    }

    public function enter(Request $request, int $grant): RedirectResponse
    {
        $this->access->enter(SupportGrant::query()->findOrFail($grant), $this->authUser($request), $request->session());

        return redirect('/agency/move');
    }

    public function moreTime(Request $request, int $grant): RedirectResponse
    {
        $this->access->askForMoreTime(SupportGrant::query()->findOrFail($grant), $this->authUser($request));

        return back()->with('status', 'We\'ve asked the agency for 7 more days.');
    }

    public function leave(Request $request): RedirectResponse
    {
        $this->access->leave($request->session(), $this->authUser($request));

        return redirect('/admin/moves');
    }
}
