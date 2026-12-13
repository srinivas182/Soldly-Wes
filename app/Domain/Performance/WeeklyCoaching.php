<?php

namespace App\Domain\Performance;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Workspace\CallList;
use App\Domain\Performance\Notifications\WeeklyCoach;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Mondays: each agent's short summary of last week against their goals, and three people to call (Sprint 33.7). */
class WeeklyCoaching
{
    public function __construct(private readonly Kpis $kpis, private readonly CallList $calls) {}

    public function send(): int
    {
        $sent = 0;
        $from = now(Kpis::TZ)->subWeek()->startOfWeek()->utc();
        $to = now(Kpis::TZ)->subWeek()->endOfWeek()->utc();
        $period = now(Kpis::TZ)->format('Y-m');
        $members = DB::table('agency_user')->where('status', 'active')->whereIn('role', [AgencyRole::Agent->value, AgencyRole::Principal->value])->get(['agency_id', 'user_id']);
        foreach ($members as $m) {
            $agency = Agency::query()->find((int) $m->agency_id);
            $user = User::query()->find((int) $m->user_id);
            if ($agency === null || $user === null) {
                continue;
            }
            $week = $this->kpis->actual($agency->id, $user->id, $from, $to);
            $card = $this->kpis->scorecard($agency->id, $user, $period);
            $hasGoals = array_sum($card['goals']) > 0;
            if (! $hasGoals && array_sum($week) === 0) {
                continue; // nothing to say yet
            }
            $well = [];
            foreach (['calls' => 'call', 'appraisals' => 'appraisal', 'listings' => 'new listing', 'sales' => 'sale'] as $k => $word) {
                if ($week[$k] > 0) {
                    $well[] = $week[$k].' '.$word.($week[$k] === 1 ? '' : 's');
                }
            }
            $slipped = [];
            foreach ($card['rows'] as $row) {
                if ($row['on_track'] === false && $row['key'] !== 'commission_cents') {
                    $slipped[] = strtolower($row['label']).' '.$row['actual'].' of '.$row['goal'];
                }
            }
            $call = array_map(fn (array $r) => ['name' => (string) $r['contact']['name'], 'why' => (string) ($r['reasons'][0] ?? ''), 'url' => url('/agent/contacts/'.$r['contact']['id'])],
                array_slice($this->calls->for($user, $agency, 3), 0, 3));
            $user->notify(new WeeklyCoach($well, $slipped, $call));
            $sent++;
        }

        return $sent;
    }
}
