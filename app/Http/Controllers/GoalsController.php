<?php

namespace App\Http\Controllers;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Performance\Kpis;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** Monthly goals: agents set their own; principals see the whole team and set anyone's (Sprint 33.7). */
class GoalsController extends Controller
{
    public function __construct(private readonly Kpis $kpis, private readonly CurrentAgency $current) {}

    public static function agentRoutes(): void
    {
        Route::put('goals', [self::class, 'mine'])->name('goals.update');
    }

    public static function agencyRoutes(): void
    {
        Route::get('goals', [self::class, 'team'])->name('goals.index');
        Route::put('goals/{user}', [self::class, 'update'])->whereNumber('user')->name('goals.update');
    }

    public function mine(Request $request): RedirectResponse
    {
        $user = $this->authUser($request);
        [$period, $goals] = $this->data($request);
        $this->kpis->setGoals($this->agencyId(), $user, $period, $goals, $user);

        return back()->with('status', 'Goals saved.');
    }

    public function update(Request $request, int $user): RedirectResponse
    {
        [$period, $goals] = $this->data($request);
        $this->kpis->setGoals($this->agencyId(), User::query()->findOrFail($user), $period, $goals, $this->authUser($request));

        return back()->with('status', 'Goals saved.');
    }

    public function team(Request $request): Response
    {
        $agencyId = $this->agencyId();
        abort_unless(in_array($this->authUser($request)->roleIn($agencyId), [AgencyRole::Principal, AgencyRole::Admin], true), 403);
        $period = is_string($request->query('month')) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $request->query('month')) === 1 ? $request->query('month') : now(Kpis::TZ)->format('Y-m');
        $members = User::query()->whereIn('id', DB::table('agency_user')->where('agency_id', $agencyId)->where('status', 'active')
            ->whereIn('role', [AgencyRole::Agent->value, AgencyRole::Principal->value])->select('user_id'))->orderBy('name')->get();

        return Inertia::render('areas/agency/goals', [
            'period' => $period,
            'measures' => Kpis::MEASURES,
            'team' => $members->map(function (User $u) use ($agencyId, $period) {
                $card = $this->kpis->scorecard($agencyId, $u, $period);

                return ['id' => $u->id, 'name' => $u->name, 'rows' => $card['rows'], 'reply' => $card['reply'], 'funnel' => $card['funnel']];
            })->values(),
        ]);
    }

    /** @return array{0: string, 1: array{calls: int, appraisals: int, listings: int, sales: int, commission_cents: int}} */
    private function data(Request $request): array
    {
        $d = $request->validate([
            'period' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'calls' => ['required', 'integer', 'min:0', 'max:5000'], 'appraisals' => ['required', 'integer', 'min:0', 'max:500'],
            'listings' => ['required', 'integer', 'min:0', 'max:500'], 'sales' => ['required', 'integer', 'min:0', 'max:500'],
            'commission' => ['required', 'integer', 'min:0', 'max:10000000'],
        ], ['period.regex' => 'Choose a month.']);

        return [(string) $d['period'], ['calls' => (int) $d['calls'], 'appraisals' => (int) $d['appraisals'], 'listings' => (int) $d['listings'], 'sales' => (int) $d['sales'], 'commission_cents' => (int) $d['commission'] * 100]];
    }

    private function agencyId(): int
    {
        return $this->current->id() ?? abort(404);
    }
}
