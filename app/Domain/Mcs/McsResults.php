<?php

namespace App\Domain\Mcs;

use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What the MCS card achieves, for HQ (Sprint 35.5): the funnel by theme, card, kind of account,
 * team size and state; reach over time against the goal that every account knows MCS within a
 * year; projects MCS won and their value; A/B tests; a weekly summary and CSV export.
 */
class McsResults
{
    /** The steps of the funnel, in order. */
    public const STEPS = ['shown', 'opened', 'book_clicked', 'booked', 'later', 'never'];

    public const GROUPINGS = ['angle' => 'Theme', 'card' => 'Card', 'kind' => 'Agency or agent', 'size' => 'Team size', 'region' => 'State'];

    public function __construct(private readonly McsPartner $mcs, private readonly AuditLogger $audit) {}

    /**
     * Counts and rates for each group between two dates.
     *
     * @return list<array{group: string, shown: int, opened: int, book_clicked: int, booked: int, later: int, never: int, referral_click: int, referral_booked: int, book_rate: float|null, booked_rate: float|null, later_rate: float|null, never_rate: float|null}>
     */
    public function funnel(Carbon $from, Carbon $to, string $by = 'angle'): array
    {
        $rows = DB::table('mcs_events')->whereBetween('created_at', [$from, $to])->whereNotNull('user_id')
            ->whereIn('event', [...self::STEPS, 'referral_click', 'referral_booked'])
            ->groupBy('user_id', 'event', 'angle', 'card_id', 'profile_id')
            ->selectRaw('user_id, event, angle, card_id, profile_id, count(*) as n')->get();
        $who = $this->accounts(array_values(array_map('intval', $rows->pluck('user_id')->unique()->all())));
        $cards = $by === 'card' ? McsCard::query()->pluck('headline', 'id') : collect();

        $groups = [];
        foreach ($rows as $row) {
            $account = $who[(int) $row->user_id] ?? ['kind' => 'Other', 'size' => 'Unknown', 'region' => 'Unknown'];
            $group = match ($by) {
                'card' => $row->profile_id !== null ? 'Tailored · '.($row->angle ?? 'no theme') : ($row->card_id !== null ? (string) ($cards[$row->card_id] ?? 'Deleted card') : 'No card'),
                'kind', 'size', 'region' => $account[$by],
                default => (string) ($row->angle ?? 'general'),
            };
            $groups[$group] ??= array_fill_keys([...self::STEPS, 'referral_click', 'referral_booked'], 0);
            $groups[$group][(string) $row->event] += (int) $row->n;
        }
        ksort($groups);

        $out = [];
        foreach ($groups as $group => $c) {
            $rate = fn (string $step) => $c['shown'] > 0 ? round($c[$step] / $c['shown'] * 100, 1) : null;
            $out[] = ['group' => (string) $group, 'shown' => $c['shown'], 'opened' => $c['opened'], 'book_clicked' => $c['book_clicked'], 'booked' => $c['booked'],
                'later' => $c['later'], 'never' => $c['never'], 'referral_click' => $c['referral_click'], 'referral_booked' => $c['referral_booked'],
                'book_rate' => $rate('book_clicked'), 'booked_rate' => $rate('booked'), 'later_rate' => $rate('later'), 'never_rate' => $rate('never')];
        }

        return $out;
    }

    /**
     * Kind (agency or agent), team-size band and state for each person.
     *
     * @param  list<int>  $userIds
     * @return array<int, array{kind: string, size: string, region: string}>
     */
    public function accounts(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $memberships = DB::table('agency_user')->join('agencies', 'agencies.id', '=', 'agency_user.agency_id')->whereIn('agency_user.user_id', $userIds)
            ->where('agency_user.status', 'active')->orderBy('agency_user.id')->get(['agency_user.user_id', 'agency_user.agency_id', 'agency_user.role', 'agencies.licence_state']);
        $sizes = DB::table('agency_user')->whereIn('agency_id', $memberships->pluck('agency_id')->unique()->all())->where('status', 'active')
            ->groupBy('agency_id')->selectRaw('agency_id, count(*) as n')->pluck('n', 'agency_id');

        $out = [];
        foreach ($memberships as $m) {
            if (isset($out[(int) $m->user_id])) {
                continue;
            }
            $n = (int) ($sizes[$m->agency_id] ?? 1);
            $out[(int) $m->user_id] = [
                'kind' => $m->role === 'agent' ? 'Agent' : 'Agency',
                'size' => match (true) {
                    $n <= 1 => '1 person', $n <= 5 => '2–5', $n <= 20 => '6–20', default => '21+'
                },
                'region' => is_string($m->licence_state) && $m->licence_state !== '' ? strtoupper($m->licence_state) : 'Unknown',
            ];
        }

        return $out;
    }

    /**
     * For each of the last months: how many accounts there were, how many had seen MCS at least
     * once, and how many had booked or recommended MCS, by the end of that month.
     *
     * @return list<array{month: string, accounts: int, seen: int, engaged: int, seen_pct: float|null, engaged_pct: float|null}>
     */
    public function reach(int $months = 12): array
    {
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $end = now('Australia/Sydney')->subMonthsNoOverflow($i)->endOfMonth()->utc();
            $accounts = DB::table('agency_user')->join('users', 'users.id', '=', 'agency_user.user_id')->where('agency_user.status', 'active')
                ->whereNull('users.platform_role')->where('agency_user.created_at', '<=', $end)->distinct()->count('agency_user.user_id');
            $seen = DB::table('mcs_events')->where('event', 'shown')->where('created_at', '<=', $end)->distinct()->count('user_id');
            $engaged = DB::table('mcs_events')->whereIn('event', ['booked', 'referral_click', 'referral_booked'])->where('created_at', '<=', $end)->distinct()->count('user_id');
            $out[] = ['month' => $end->copy()->setTimezone('Australia/Sydney')->format('M Y'), 'accounts' => $accounts, 'seen' => $seen, 'engaged' => $engaged,
                'seen_pct' => $accounts > 0 ? round(min($seen, $accounts) / $accounts * 100, 1) : null,
                'engaged_pct' => $accounts > 0 ? round(min($engaged, $accounts) / $accounts * 100, 1) : null];
        }

        return $out;
    }

    /**
     * Projects MCS won: value and count by theme (or "Referral" and "Other").
     *
     * @return list<array{group: string, projects: int, value_cents: int}>
     */
    public function revenue(Carbon $from, Carbon $to): array
    {
        return array_values(DB::table('mcs_projects')->whereBetween('won_on', [$from->toDateString(), $to->toDateString()])
            ->selectRaw("case when source = 'referral' then 'Referral' when source = 'other' then 'Other' else coalesce(angle, 'general') end as grp, count(*) as projects, sum(value_cents) as value")
            ->groupBy('grp')->orderByDesc('value')->get()
            ->map(fn ($r) => ['group' => (string) $r->grp, 'projects' => (int) $r->projects, 'value_cents' => (int) $r->value])->all());
    }

    /** @param  array{title: string, value_cents: int, won_on: string, source: string, card_id?: int|null, angle?: string|null, user_id?: int|null, referrer_user_id?: int|null, note?: string|null}  $data */
    public function recordProject(array $data, User $by): int
    {
        $angle = $data['angle'] ?? null;
        if (($data['card_id'] ?? null) !== null && $angle === null) {
            $angle = McsCard::query()->whereKey($data['card_id'])->value('angle');
        }
        $id = (int) DB::table('mcs_projects')->insertGetId([...$data, 'angle' => $angle, 'recorded_by' => $by->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit->log('mcs.project_recorded', null, [], ['project' => $id, 'value_cents' => $data['value_cents']], $by);

        return $id;
    }

    /**
     * Decide A/B tests: once every version has been shown enough, the version with the best
     * "Book" rate stays on and the others are turned off.
     *
     * @return list<string> the groups decided
     */
    public function decideTests(): array
    {
        $min = max(20, (int) $this->mcs->settings()['ab_min_shown']);
        $decided = [];
        $groups = McsCard::query()->whereNotNull('ab_group')->where('active', true)->get()->groupBy('ab_group');
        foreach ($groups as $group => $versions) {
            if ($versions->count() < 2) {
                continue;
            }
            $counts = DB::table('mcs_events')->whereIn('card_id', $versions->pluck('id')->all())->whereIn('event', ['shown', 'book_clicked'])
                ->groupBy('card_id', 'event')->selectRaw('card_id, event, count(*) as n')->get();
            $shown = fn (int $id) => (int) ($counts->first(fn ($c) => (int) $c->card_id === $id && $c->event === 'shown')->n ?? 0);
            $clicks = fn (int $id) => (int) ($counts->first(fn ($c) => (int) $c->card_id === $id && $c->event === 'book_clicked')->n ?? 0);
            if ($versions->contains(fn (McsCard $c) => $shown($c->id) < $min)) {
                continue;
            }
            $winner = $versions->sortByDesc(fn (McsCard $c) => [$clicks($c->id) / max(1, $shown($c->id)), -$c->id])->first();
            foreach ($versions as $card) {
                if ($card->id !== $winner?->id) {
                    $card->forceFill(['active' => false, 'ab_retired_at' => now()])->save();
                }
            }
            $this->audit->log('mcs.ab_decided', null, [], ['group' => $group, 'winner' => $winner?->id], null);
            $decided[] = (string) $group;
        }

        return $decided;
    }

    /** The funnel as CSV for a spreadsheet. */
    public function csv(Carbon $from, Carbon $to, string $by): string
    {
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            return '';
        }
        fputcsv($out, [self::GROUPINGS[$by] ?? 'Theme', 'Shown', 'Opened', 'Clicked Book', 'Booked', 'Not now', 'Don\'t show again', 'Referral clicks', 'Referrals booked',
            'Book rate %', 'Booked rate %', 'Not now rate %', 'Don\'t show rate %'], escape: '');
        foreach ($this->funnel($from, $to, $by) as $r) {
            // Guard against spreadsheet formulas in card headlines.
            $label = preg_match('/^[=+\-@]/', $r['group']) === 1 ? "'".$r['group'] : $r['group'];
            fputcsv($out, [$label, $r['shown'], $r['opened'], $r['book_clicked'], $r['booked'], $r['later'], $r['never'], $r['referral_click'], $r['referral_booked'],
                $r['book_rate'], $r['booked_rate'], $r['later_rate'], $r['never_rate']], escape: '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /**
     * Last week in a few numbers, for the Monday email to HQ.
     *
     * @return array{shown: int, book_clicked: int, booked: int, never: int, referral_booked: int, book_rate: float|null, best: string|null, seen_pct: float|null, won_cents: int, won: int}
     */
    public function weekly(): array
    {
        $to = now();
        $from = $to->copy()->subDays(7);
        $rows = $this->funnel($from, $to, 'angle');
        $sum = fn (string $k): int => (int) array_sum(array_column($rows, $k));
        $best = collect($rows)->filter(fn ($r) => $r['shown'] >= 10)->sortByDesc('book_rate')->first();
        $reach = $this->reach(1)[0];
        $won = DB::table('mcs_projects')->where('won_on', '>=', $from->toDateString());

        return ['shown' => $sum('shown'), 'book_clicked' => $sum('book_clicked'), 'booked' => $sum('booked'), 'never' => $sum('never'), 'referral_booked' => $sum('referral_booked'),
            'book_rate' => $sum('shown') > 0 ? round($sum('book_clicked') / $sum('shown') * 100, 1) : null, 'best' => $best['group'] ?? null,
            'seen_pct' => $reach['seen_pct'], 'won_cents' => (int) (clone $won)->sum('value_cents'), 'won' => (clone $won)->count()];
    }

    /** Email the weekly summary to HQ super admins. Returns how many were sent. */
    public function sendWeekly(): int
    {
        $admins = User::query()->where('platform_role', PlatformRole::SuperAdmin)->get();
        if ($admins->isEmpty()) {
            return 0;
        }
        $summary = $this->weekly();
        foreach ($admins as $admin) {
            $admin->notify(new McsWeeklySummary($summary));
        }

        return $admins->count();
    }
}
