<?php

namespace App\Http\Controllers\Leads;

use App\Domain\Leads\AgentActivity;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** What each agent brings in (Sprint 47.2), for principals and admins. */
class AgentActivityController extends Controller
{
    public const RANGES = [7, 30, 90, 365];

    public function __construct(private readonly CurrentAgency $current, private readonly AgentActivity $activity) {}

    public static function routes(): void
    {
        Route::get('agent-activity', [self::class, 'index'])->defaults('area', 'agency')->name('agent-activity');
    }

    public function index(Request $request): Response
    {
        $agency = $this->current->get();
        abort_if($agency === null || $this->current->role()?->canManageTeam() !== true, 403);
        $days = in_array((int) $request->query('days', 30), self::RANGES, true) ? (int) $request->query('days', 30) : 30;

        return Inertia::render('leads/agent-activity', [
            'days' => $days,
            'ranges' => self::RANGES,
            'agents' => $this->activity->for($agency, now()->subDays($days), now()),
        ]);
    }
}
