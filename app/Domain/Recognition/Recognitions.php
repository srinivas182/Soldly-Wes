<?php

namespace App\Domain\Recognition;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Recognition\Models\Recognition;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * 15-day recognition (Sprint 42.7). Periods are the 1st–15th and the 16th–end of each month (Sydney time).
 * At the end of a period: HQ sends each agency a note on what the team achieved, and each agent with real wins
 * gets a draft their principal can add a line to and send. Built only from real numbers: no wins, no note.
 */
class Recognitions
{
    public const TZ = 'Australia/Sydney';

    /** What we count, with the words for one and for many. */
    public const STATS = [
        'listings_live' => ['a new listing went live', '%d new listings went live'],
        'sold' => ['a home sold', '%d homes sold'],
        'offers_accepted' => ['an offer was accepted', '%d offers were accepted'],
        'open_homes' => ['an open home run', '%d open homes run'],
        'enquiries_replied' => ['an enquiry answered', '%d enquiries answered'],
        'lessons' => ['an Academy lesson finished', '%d Academy lessons finished'],
        'practice' => ['an AI practice conversation', '%d AI practice conversations'],
    ];

    public function __construct(private readonly Settings $settings) {}

    public function hqOn(): bool
    {
        return (bool) $this->settings->get('recognition.enabled', true);
    }

    public function on(Agency $agency): bool
    {
        return $this->hqOn() && $agency->recognition_on;
    }

    /**
     * The period that has just ended, if today starts a new one (the 1st or the 16th), else null.
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    public function endedToday(?Carbon $today = null): ?array
    {
        $today = ($today ?? now(self::TZ))->copy()->timezone(self::TZ)->startOfDay();
        if ($today->day === 1) {
            $start = $today->copy()->subMonthNoOverflow()->day(16);

            return [$start, $today->copy()->subDay()];
        }
        if ($today->day === 16) {
            return [$today->copy()->day(1), $today->copy()->day(15)];
        }

        return null;
    }

    /**
     * Writes this period's recognition for one agency. Safe to run twice.
     *
     * @return array{agency: bool, agents: int}
     */
    public function prepare(Agency $agency, Carbon $start, Carbon $end): array
    {
        $done = ['agency' => false, 'agents' => 0];
        if (! $this->on($agency)) {
            return $done;
        }
        $members = DB::table('agency_user')->where('agency_id', $agency->id)->where('status', MembershipStatus::Active->value)->get(['user_id', 'role']);
        $team = array_fill_keys(array_keys(self::STATS), 0);
        $people = 0;
        foreach ($members as $m) {
            $stats = $this->stats((int) $m->user_id, $agency->id, $start, $end);
            foreach ($stats as $k => $n) {
                $team[$k] += $n;
            }
            $score = array_sum($stats);
            if (in_array((string) $m->role, [AgencyRole::Agent->value, AgencyRole::Assistant->value], true) && $score > 0) {
                $user = User::query()->find((int) $m->user_id);
                if ($user === null) {
                    continue;
                }
                $people++;
                $rec = Recognition::query()->firstOrCreate(
                    ['agency_id' => $agency->id, 'kind' => 'agent', 'user_id' => $user->id, 'period_start' => $start->toDateString()],
                    ['period_end' => $end->toDateString(), 'stats' => $stats, 'text' => $this->agentText($user, $stats), 'status' => 'draft'],
                );
                $done['agents'] += $rec->wasRecentlyCreated ? 1 : 0;
            }
        }
        // The team totals count each listing once, even when two people worked on it.
        $team = array_merge($team, $this->agencyListingStats($agency->id, $start, $end));
        if (array_sum($team) > 0) {
            $rec = Recognition::query()->firstOrCreate(
                ['agency_id' => $agency->id, 'kind' => 'agency', 'user_id' => null, 'period_start' => $start->toDateString()],
                ['period_end' => $end->toDateString(), 'stats' => $team, 'text' => $this->agencyText($agency, $team, $people), 'status' => 'sent', 'sent_at' => now()],
            );
            $done['agency'] = $rec->wasRecentlyCreated;
        }

        return $done;
    }

    /**
     * One person's real numbers for the period.
     *
     * @return array<string, int>
     */
    public function stats(int $userId, int $agencyId, Carbon $start, Carbon $end): array
    {
        [$from, $to] = [$start->copy()->timezone(self::TZ)->startOfDay()->utc(), $end->copy()->timezone(self::TZ)->endOfDay()->utc()];
        $listings = fn () => DB::table('listings')->where('agency_id', $agencyId)->where('lead_agent_id', $userId);

        return [
            'listings_live' => $this->count(fn () => $listings()->whereBetween('listed_at', [$from, $to])->count()),
            'sold' => $this->count(fn () => $listings()->whereBetween('sold_at', [$from, $to])->count()),
            'offers_accepted' => $this->count(fn () => DB::table('offers')->join('listings', 'listings.id', '=', 'offers.listing_id')
                ->where('listings.agency_id', $agencyId)->where('listings.lead_agent_id', $userId)->where('offers.status', 'accepted')->whereBetween('offers.decided_at', [$from, $to])->count()),
            'open_homes' => $this->count(fn () => DB::table('inspections')->join('listings', 'listings.id', '=', 'inspections.listing_id')
                ->where('listings.agency_id', $agencyId)->whereNull('inspections.cancelled_at')->whereBetween('inspections.starts_at', [$from, min($to, now())])
                ->where(fn ($q) => $q->where('inspections.host_user_id', $userId)->orWhere(fn ($q) => $q->whereNull('inspections.host_user_id')->where('listings.lead_agent_id', $userId)))->count()),
            'enquiries_replied' => $this->count(fn () => DB::table('enquiries')->where('agency_id', $agencyId)->where('assigned_to', $userId)->whereBetween('first_replied_at', [$from, $to])->count()),
            'lessons' => $this->count(fn () => DB::table('academy_progress')->where('user_id', $userId)->whereBetween('completed_at', [$from, $to])->count()),
            'practice' => $this->count(fn () => DB::table('academy_sim_sessions')->where('user_id', $userId)->where('status', 'finished')->whereBetween('finished_at', [$from, $to])->count()),
        ];
    }

    /** @return array<string, int> */
    private function agencyListingStats(int $agencyId, Carbon $start, Carbon $end): array
    {
        [$from, $to] = [$start->copy()->timezone(self::TZ)->startOfDay()->utc(), $end->copy()->timezone(self::TZ)->endOfDay()->utc()];

        return [
            'listings_live' => $this->count(fn () => DB::table('listings')->where('agency_id', $agencyId)->whereBetween('listed_at', [$from, $to])->count()),
            'sold' => $this->count(fn () => DB::table('listings')->where('agency_id', $agencyId)->whereBetween('sold_at', [$from, $to])->count()),
        ];
    }

    /** @param  array<string, int>  $stats */
    public static function phrases(array $stats): string
    {
        $parts = [];
        foreach (self::STATS as $key => [$one, $many]) {
            $n = (int) ($stats[$key] ?? 0);
            if ($n > 0) {
                $parts[] = $n === 1 ? $one : sprintf($many, $n);
            }
        }
        if (count($parts) > 1) {
            $last = array_pop($parts);

            return implode(', ', $parts).' and '.$last;
        }

        return $parts[0] ?? '';
    }

    /** @param  array<string, int>  $stats */
    private function agentText(User $user, array $stats): string
    {
        $first = Str::before($user->name, ' ');

        return "Well done, {$first}. In the last fortnight: ".self::phrases($stats).'. Thank you for the work behind every one of these.';
    }

    /** @param  array<string, int>  $stats */
    private function agencyText(Agency $agency, array $stats, int $people): string
    {
        $who = $people > 0 ? ' '.$people.' '.($people === 1 ? 'person' : 'people').' on your team had wins to celebrate.' : '';

        return Brand::text("From everyone at {brand}: congratulations, {$agency->name}. In the last fortnight: ").self::phrases($stats).'.'.$who;
    }

    /** @param  callable(): int  $fn */
    private function count(callable $fn): int
    {
        try {
            return (int) DB::transaction(fn () => $fn());
        } catch (Throwable) {
            return 0; // a figure we can't read is left out, never guessed
        }
    }
}
