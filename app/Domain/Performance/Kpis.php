<?php

namespace App\Domain\Performance;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Leads\Models\LeadContext;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Listing\Enums\ListingStatus;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Goals and KPIs (Sprint 33.7). Everything is counted from what the agent already does in Soldly:
 * calls logged, appraisals done, listings live, homes sold and their commission. Nothing is typed in.
 */
class Kpis
{
    public const MEASURES = ['calls' => 'Calls', 'appraisals' => 'Appraisals', 'listings' => 'New listings', 'sales' => 'Sales', 'commission_cents' => 'Commission'];

    public const TZ = 'Australia/Sydney';

    /** @return array{calls: int, appraisals: int, listings: int, sales: int, commission_cents: int} */
    public function goals(int $agencyId, int $userId, string $period): array
    {
        $row = DB::table('agent_goals')->where('agency_id', $agencyId)->where('user_id', $userId)->where('period', $period)->first();

        return ['calls' => (int) ($row->calls ?? 0), 'appraisals' => (int) ($row->appraisals ?? 0), 'listings' => (int) ($row->listings ?? 0), 'sales' => (int) ($row->sales ?? 0), 'commission_cents' => (int) ($row->commission_cents ?? 0)];
    }

    /**
     * The agent sets their own; a principal or admin can set anyone's.
     *
     * @param  array{calls: int, appraisals: int, listings: int, sales: int, commission_cents: int}  $goals
     */
    public function setGoals(int $agencyId, User $agent, string $period, array $goals, User $by): void
    {
        $manager = in_array($by->roleIn($agencyId), [AgencyRole::Principal, AgencyRole::Admin], true);
        abort_unless($by->id === $agent->id || $manager, 403);
        abort_if($agent->roleIn($agencyId) === null, 404);
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) !== 1) {
            throw ValidationException::withMessages(['period' => 'Choose a month.']);
        }
        DB::table('agent_goals')->updateOrInsert(['agency_id' => $agencyId, 'user_id' => $agent->id, 'period' => $period],
            [...array_map(fn ($v) => max(0, (int) $v), $goals), 'set_by' => $by->id, 'updated_at' => now(), 'created_at' => now()]);
    }

    /**
     * What actually happened between two times.
     *
     * @return array{calls: int, appraisals: int, listings: int, sales: int, commission_cents: int}
     */
    public function actual(int $agencyId, int $userId, Carbon $from, Carbon $to): array
    {
        $sold = DB::table('listings')->where('agency_id', $agencyId)->where('lead_agent_id', $userId)->whereNull('deleted_at')->whereBetween('sold_at', [$from, $to])->pluck('id');
        $commission = PipelineDeal::query()->withoutGlobalScopes()->where('agency_id', $agencyId)->whereIn('listing_id', $sold)->get()->sum(fn (PipelineDeal $d) => $d->commissionCents() ?? 0);

        return [
            'calls' => DB::table('contact_activities')->where('agency_id', $agencyId)->where('user_id', $userId)->where('kind', 'call')->whereBetween('happened_at', [$from, $to])->count(),
            'appraisals' => DB::table('appraisals')->where('agent_id', $userId)->whereNull('cancelled_at')->whereBetween('completed_at', [$from, $to])
                ->whereIn('pipeline_deal_id', DB::table('pipeline_deals')->where('agency_id', $agencyId)->select('id'))->count(),
            'listings' => DB::table('listings')->where('agency_id', $agencyId)->where('lead_agent_id', $userId)->whereNull('deleted_at')->whereBetween('listed_at', [$from, $to])->count(),
            'sales' => $sold->count(),
            'commission_cents' => (int) $commission,
        ];
    }

    /**
     * The scorecard: this month's goals against actuals, where they should be by now, conversion,
     * speed to reply and where wins came from.
     *
     * @return array<string, mixed>
     */
    public function scorecard(int $agencyId, User $agent, ?string $period = null): array
    {
        $period ??= now(self::TZ)->format('Y-m');
        $start = Carbon::createFromFormat('Y-m-d H:i', $period.'-01 00:00', self::TZ) ?: now(self::TZ)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $now = now(self::TZ);
        $through = $now->between($start, $end) ? ($now->diffInSeconds($start, true) / max(1, $end->diffInSeconds($start, true))) : ($now->gt($end) ? 1.0 : 0.0);
        $goals = $this->goals($agencyId, $agent->id, $period);
        $actual = $this->actual($agencyId, $agent->id, $start->copy()->utc(), $end->copy()->utc());
        $rows = [];
        foreach (self::MEASURES as $key => $label) {
            $goal = $goals[$key];
            $rows[] = ['key' => $key, 'label' => $label, 'goal' => $goal, 'actual' => $actual[$key], 'pace' => $goal > 0 ? (int) round($goal * $through) : null,
                'on_track' => $goal === 0 ? null : $actual[$key] >= (int) floor($goal * $through)];
        }

        return ['period' => $period, 'month' => $start->format('F Y'), 'through' => round($through, 2), 'rows' => $rows, 'goals' => $goals,
            'funnel' => $this->funnel($agencyId, $agent->id), 'reply' => $this->replySpeed($agencyId, $agent->id), 'sources' => $this->sources($agencyId, $agent->id)];
    }

    /**
     * Leads in the last six months and how far they got: appraisal, listing, sale.
     *
     * @return list<array{step: string, count: int, rate: int|null}>
     */
    public function funnel(int $agencyId, int $userId): array
    {
        $deals = DB::table('pipeline_deals')->where('agency_id', $agencyId)->where('agent_id', $userId)->where('created_at', '>=', now()->subMonths(6));
        $leads = (clone $deals)->count();
        $appraised = (clone $deals)->where(fn ($q) => $q->whereIn('stage', ['appraised', 'proposal_sent', 'authority_signed', 'listed', 'under_offer', 'sold', 'settled'])
            ->orWhereExists(fn ($e) => $e->from('appraisals')->whereColumn('appraisals.pipeline_deal_id', 'pipeline_deals.id')->whereNotNull('completed_at')))->count();
        $listed = (clone $deals)->whereNotNull('listing_id')->count();
        $sold = (clone $deals)->whereNotNull('listing_id')->whereIn('listing_id', DB::table('listings')->where('status', ListingStatus::Sold->value)->select('id'))->count();
        $rate = fn (int $n, int $of): ?int => $of > 0 ? (int) round($n / $of * 100) : null;

        return [
            ['step' => 'Leads', 'count' => $leads, 'rate' => null],
            ['step' => 'Appraised', 'count' => $appraised, 'rate' => $rate($appraised, $leads)],
            ['step' => 'Listed', 'count' => $listed, 'rate' => $rate($listed, $appraised)],
            ['step' => 'Sold', 'count' => $sold, 'rate' => $rate($sold, $listed)],
        ];
    }

    /**
     * How fast they answer new enquiries (last 30 days): the middle time and the share within 15 minutes.
     *
     * @return array{median_minutes: int|null, within_15: int|null, answered: int}
     */
    public function replySpeed(int $agencyId, int $userId): array
    {
        $minutes = DB::table('conversations')->where('agency_id', $agencyId)->where('assigned_to', $userId)->whereNotNull('first_replied_at')->where('created_at', '>=', now()->subDays(30))
            ->get(['created_at', 'first_replied_at'])->map(fn ($c) => max(0, (int) round(Carbon::parse($c->created_at)->diffInMinutes(Carbon::parse($c->first_replied_at), true))))->sort()->values();
        $n = $minutes->count();

        return ['median_minutes' => $n > 0 ? (int) $minutes[intdiv($n, 2)] : null, 'within_15' => $n > 0 ? (int) round($minutes->filter(fn ($m) => $m <= 15)->count() / $n * 100) : null, 'answered' => $n];
    }

    /**
     * Where the last 12 months' listings won came from.
     *
     * @return list<array{source: string, listings: int}>
     */
    public function sources(int $agencyId, int $userId): array
    {
        $rows = DB::table('pipeline_deals')->where('agency_id', $agencyId)->where('agent_id', $userId)->whereNotNull('listing_id')->where('updated_at', '>=', now()->subYear())
            ->selectRaw('source, count(*) as n')->groupBy('source')->orderByDesc('n')->pluck('n', 'source');
        $label = fn (string $s): string => match ($s) {
            'booking', 'agent_site' => 'Booked online',
            'referral' => 'Referral',
            'ad' => 'Ads',
            default => LeadContext::SOURCES[$s] ?? ucfirst(str_replace('_', ' ', $s)),
        };
        $out = [];
        foreach ($rows as $source => $n) {
            $out[] = ['source' => $label((string) $source), 'listings' => (int) $n];
        }

        return $out;
    }
}
