<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agency\Move\AgencyMove;
use App\Domain\Agency\Move\AgencyMoves;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** Every agency moving to Soldly, for Soldly's team (Sprint 34.1). */
class MovesController extends Controller
{
    public function __construct(private readonly AgencyMoves $moves) {}

    public static function routes(): void
    {
        Route::middleware('platform:super_admin,support')->get('moves', [self::class, 'index'])->name('moves');
    }

    public function index(): Response
    {
        $rows = AgencyMove::query()->with('agency')->orderByRaw("case when status = 'moving' then 0 else 1 end")->orderBy('old_system_ends_on')->limit(200)->get()
            ->map(function (AgencyMove $move): array {
                $progress = $this->moves->progress($move->agency, $move);

                return [
                    'agency' => ['id' => $move->agency_id, 'name' => $move->agency->name],
                    'source' => $this->moves->sourceLabel($move),
                    'status' => $move->status,
                    'ends_on' => $move->old_system_ends_on?->toDateString(),
                    'days_left' => $progress['days_left'],
                    'steps' => $progress['steps'],
                    'done' => $progress['done'],
                    'total' => $progress['total'],
                    'counts' => $progress['counts'],
                    'held' => count((array) ($move->go_live_report['held'] ?? [])),
                    'updated_at' => $move->updated_at->toIso8601String(),
                ];
            })->values();

        return Inertia::render('admin/moves', ['moves' => $rows, 'labels' => AgencyMoves::STEP_LABELS, 'assisted' => app(AssistedMovesController::class)->queue()]); // Sprint 34.5
    }
}
