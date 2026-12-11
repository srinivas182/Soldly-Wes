<?php

namespace App\Domain\Marketplace;

use App\Domain\Geo\Models\Suburb;
use App\Domain\Marketplace\Models\AgencyMarketplace;
use App\Domain\Marketplace\Models\HelpTask;
use App\Domain\Marketplace\Models\HelpTaskOffer;
use App\Domain\Marketplace\Models\MarketplaceStatement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Get Help numbers (Sprint 10.4): the nightly ranking snapshot, the monthly statement of Assisted
 * and signboard jobs SoldSolo pays agencies for, and the figures behind scorecards and reports.
 */
class MarketplaceReports
{
    public function __construct(private readonly MarketplaceRanking $ranking) {}

    /** Where each agency ranks, for each task, in the suburbs it covers by name. Returns rows written. */
    public function snapshot(?Carbon $on = null): int
    {
        $on = ($on ?? now())->toDateString();
        $suburbIds = DB::table('agency_marketplace_suburb')->distinct()->pluck('suburb_id')
            ->merge(AgencyMarketplace::query()->where('active', true)->whereNotNull('base_suburb_id')->pluck('base_suburb_id'))->unique();
        $rows = 0;
        foreach (Suburb::query()->whereIn('id', $suburbIds)->get() as $suburb) {
            foreach (array_keys((array) config('marketplace.tasks')) as $task) {
                foreach ($this->ranking->rank($suburb, $task, false) as $i => $r) {
                    DB::table('marketplace_rank_snapshots')->upsert([[
                        'taken_on' => $on, 'suburb_id' => $suburb->id, 'task_type' => $task, 'agency_id' => $r['marketplace']->agency_id,
                        'position' => $i + 1, 'score' => $r['score'],
                    ]], ['taken_on', 'suburb_id', 'task_type', 'agency_id'], ['position', 'score']);
                    $rows++;
                }
            }
        }

        return $rows;
    }

    /** Statements for the jobs SoldSolo pays for (Assisted and signboards), confirmed in the month. */
    public function statements(Carbon $month): int
    {
        $start = $month->copy()->startOfMonth();
        $tasks = HelpTask::query()->where('assisted', true)->where('status', 'confirmed')->whereNotNull('agency_id')
            ->whereBetween('confirmed_at', [$start, $start->copy()->endOfMonth()])->orderBy('confirmed_at')->get()->groupBy('agency_id');
        $bps = (int) config('marketplace.fee_bps');
        foreach ($tasks as $agencyId => $jobs) {
            $lines = $jobs->map(fn (HelpTask $t) => ['task' => $t->id, 'label' => $t->label().($t->stage === 'remove' ? ' (take down)' : ''), 'address' => $t->address,
                'done' => $t->confirmed_at?->toDateString() ?? '', 'price' => $t->price_cents, 'fee' => (int) round($t->price_cents * $bps / 10000)])->values()->all();
            $gross = array_sum(array_column($lines, 'price'));
            $fee = array_sum(array_column($lines, 'fee'));
            MarketplaceStatement::query()->updateOrCreate(['agency_id' => $agencyId, 'month' => $start->toDateString()], [
                'jobs' => count($lines), 'gross_cents' => $gross, 'fee_cents' => $fee, 'payable_cents' => $gross - $fee, 'lines' => $lines,
            ]);
        }

        return $tasks->count();
    }

    /**
     * Jobs, answers and earnings for an agency, or one of its agents.
     *
     * @param  list<int>|null  $agentProfileIds
     * @return array{jobs: int, offered: int, accepted: int, accepted_rate: float|null, response: string|null, earned_cents: int, cancelled: int, by_task: list<array{task: string, jobs: int, earned: int}>}
     */
    public function figures(int $agencyId, ?array $agentProfileIds = null, ?Carbon $since = null): array
    {
        $tasks = HelpTask::query()->where('agency_id', $agencyId)->when($agentProfileIds !== null, fn ($q) => $q->whereIn('agent_profile_id', $agentProfileIds))
            ->when($since !== null, fn ($q) => $q->where('created_at', '>=', $since))->get();
        $confirmed = $tasks->where('status', 'confirmed');
        $bps = (int) config('marketplace.fee_bps');
        $earned = fn (HelpTask $t) => $t->price_cents - (int) round($t->price_cents * $bps / 10000);
        $offers = HelpTaskOffer::query()->where('agency_id', $agencyId)->whereNotNull('offered_at')->whereIn('response', ['accepted', 'declined', 'missed', 'suggested'])
            ->when($since !== null, fn ($q) => $q->where('offered_at', '>=', $since))->get();
        $stats = app(AgencyStats::class)->for($agencyId);

        return [
            'jobs' => $confirmed->count(),
            'offered' => $offers->count(),
            'accepted' => $offers->where('response', 'accepted')->count(),
            'accepted_rate' => $offers->isEmpty() ? null : round($offers->where('response', 'accepted')->count() / $offers->count(), 2),
            'response' => $stats['response_label'],
            'earned_cents' => (int) $confirmed->sum($earned),
            'cancelled' => $tasks->where('cancelled_by', 'agency')->count(),
            'by_task' => array_values($confirmed->groupBy('task_type')->map(fn ($g, $type) => ['task' => (string) config("marketplace.tasks.{$type}.label", $type), 'jobs' => $g->count(), 'earned' => (int) $g->sum($earned)])->all()),
        ];
    }
}
